<?php

namespace App\Repositories;

use App\Support\ResolvesServices;
use DateTime;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class BillingRepository
{
    use ResolvesServices;

    // False once a statement in the open transaction failed. Shared with the repositories that call event() and issue() inside theirs.
    public $trans_ok = true;

    public function begin()
    {
        DB::beginTransaction();
        $this->trans_ok = true;
    }

    // For a statement whose result legacy never read: a failure returned FALSE, marked the transaction failed and the code carried on to its
    // end-of-transaction check. Reads legacy chained on (->row_array(), count_all_results) were fatal when they failed, so they stay outside this.
    public function soft($statement)
    {
        try {
            return $statement();
        } catch (QueryException $e) {
            $this->trans_ok = false;

            return false;
        }
    }

    public function cents($v)
    {
        return (int) round((float) $v * 100);
    }

    public function decimal($v)
    {
        return number_format($v / 100, 2, '.', '');
    }

    public function by_token($token)
    {
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) ? DB::table('bookings')->where('access_token', $token)->first() : null;
    }

    public function event($id, $message, $actor = null)
    {
        $this->soft(fn () => DB::table('booking_events')->insert(['booking_id' => $id, 'message' => $message, 'actor_id' => $actor, 'created_at' => date('Y-m-d H:i:s')]));
    }

    public function invoice($id)
    {
        return DB::table('invoices')->where('booking_id', $id)->first();
    }

    /** Extra costs merged into this booking's bill (visa fee, extra night ...), oldest first. */
    public function charges($id)
    {
        return DB::table('booking_charges')->where('booking_id', $id)->orderBy('id')->get()->all();
    }

    /** Extras the customer chose when booking. Already inside bookings.total_price (as addons_total). */
    public function addons($id)
    {
        return DB::table('booking_addons')->where('booking_id', $id)->orderBy('id')->get()->all();
    }

    /** What the booking's bill comes to in cents: the tour price plus the merged charges. */
    public function bill_total($b)
    {
        $extra = DB::table('booking_charges')->where('booking_id', $b['id'])->sum('amount');

        return $this->cents($b['total_price']) + $this->cents($extra);
    }

    /**
     * Adds a line to the booking's bill. The invoice total follows, so the customer pays it through the usual
     * payment page. When the bill was settled or its due date is near, payment is given until $hours from now
     * (never past the departure day), as extend() does.
     */
    public function add_charge($id, array $item, $hours = 72)
    {
        $b = $this->lock($id);
        if (! $b || $b['status'] === 'cancelled') {
            return $this->fail('เพิ่มค่าใช้จ่ายได้เฉพาะการจองที่ยังไม่ยกเลิก');
        }
        $actor = session('admin_id') ?: null;
        $this->soft(fn () => DB::table('booking_charges')->insert($item + ['booking_id' => $id, 'created_by' => $actor, 'created_at' => date('Y-m-d H:i:s')]));
        $invoice = $this->invoice($id);
        if ($invoice) {
            $data = ['total_amount' => $this->decimal($this->bill_total($b))];
            $due = min(date('Y-m-d H:i:s', time() + $hours * 3600), $b['start_date'].' 23:59:59');
            if ($this->paid($id) > 0) {
                if ($invoice['balance_due_at'] < $due) {
                    $data['balance_due_at'] = $due;
                }
            } elseif ($invoice['payment_due_at'] < $due) {
                $data += ['payment_due_at' => $due, 'balance_due_at' => max($invoice['balance_due_at'], $due)];
            }
            $this->soft(fn () => DB::table('invoices')->where('id', $invoice['id'])->update($data));
        }
        $this->event($id, 'เพิ่มค่าใช้จ่ายรวมในการจอง: '.$item['description'].' ฿'.money($item['amount']), $actor);

        return $this->finish();
    }

    /** Removes a merged line, unless that would bring the bill below what was already paid or a payment is in progress. */
    public function remove_charge($id, $chargeId)
    {
        $b = $this->lock($id);
        $c = DB::table('booking_charges')->where('booking_id', $id)->where('id', $chargeId)->first();
        if (! $b || ! $c) {
            return $this->fail('ไม่พบรายการค่าใช้จ่ายนี้');
        }
        $s = $this->state($b);
        if ($s['active']) {
            return $this->fail('มีรายการชำระที่กำลังดำเนินการหรือรอตรวจสลิปอยู่ กรุณาจัดการรายการนั้นก่อน');
        }
        $total = $this->bill_total($b) - $this->cents($c['amount']);
        if ($total < $s['paid']) {
            return $this->fail('ลบไม่ได้ เพราะยอดรวมจะต่ำกว่ายอดที่ลูกค้าชำระแล้ว');
        }
        $this->soft(fn () => DB::table('booking_charges')->where('id', $c['id'])->delete());
        if ($s['invoice']) {
            $this->soft(fn () => DB::table('invoices')->where('id', $s['invoice']['id'])->update(['total_amount' => $this->decimal($total)]));
        }
        $this->event($id, 'ลบค่าใช้จ่ายรวมในการจอง: '.$c['description'].' ฿'.money($c['amount']), session('admin_id') ?: null);

        return $this->finish();
    }

    public function paid($id)
    {
        $r = DB::table('payments')->selectRaw('SUM(reported_amount) AS paid')->where('booking_id', $id)->where('status', 'approved')->first();

        return $this->cents($r['paid'] ?? 0);
    }

    public function account()
    {
        $s = $this->trips->settings();

        return array_intersect_key($s, array_flip(['company_name', 'company_address', 'company_tax_id', 'phone', 'email', 'bank_name', 'bank_account', 'bank_holder', 'promptpay_number', 'payment_qr']));
    }

    public function account_ready($a)
    {
        return ! empty($a['bank_holder']) && ((! empty($a['bank_name']) && ! empty($a['bank_account'])) || ! empty($a['promptpay_number']) || ! empty($a['payment_qr']));
    }

    /**
     * Payment terms an admin sets for one booking instead of the program's deposit rules, read from the form in
     * admin/payment_terms_fields. Returns null for "use the program's rules" and on error (with $error set).
     * pay_mode=deposit: deposit_amount, deposit_due, balance_due; pay_mode=full: full_due. Times come as 'Y-m-d\TH:i'.
     */
    public function posted_terms(array $post, &$error = null, $afterPayment = false)
    {
        $error = null;
        $mode = $post['pay_mode'] ?? 'program';
        if ($mode === 'program' || $mode === '' || $mode === null) {
            return null;
        }
        if (! in_array($mode, ['deposit', 'full'], true)) {
            $error = 'รูปแบบการชำระเงินไม่ถูกต้อง';

            return null;
        }
        $time = function ($key) use ($post) {
            $v = $post[$key] ?? '';
            $t = is_string($v) ? DateTime::createFromFormat('!Y-m-d\TH:i', $v) : false;

            return $t && $t->format('Y-m-d\TH:i') === $v ? $t->format('Y-m-d H:i:00') : null;
        };
        $now = date('Y-m-d H:i:s');
        if ($mode === 'full') {
            $due = $time('full_due');
            if (! $due || $due <= $now) {
                $error = 'ระบุวันเวลาที่ต้องชำระเต็มจำนวน และต้องเป็นเวลาหลังจากตอนนี้';

                return null;
            }

            return ['mode' => 'full', 'due' => $due];
        }
        $amount = $post['deposit_amount'] ?? '';
        $amount = is_string($amount) ? str_replace(',', '', trim($amount)) : '';
        if (! preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $amount) || $this->cents($amount) <= 0) {
            $error = 'ระบุยอดมัดจำเป็นตัวเลขมากกว่า 0';

            return null;
        }
        $depositDue = $time('deposit_due');
        $balanceDue = $time('balance_due');
        // Once money came in the deposit stage is over: its date is only a record and may lie in the past.
        if (! $depositDue || (! $afterPayment && $depositDue <= $now)) {
            $error = 'ระบุวันเวลาชำระมัดจำ และต้องเป็นเวลาหลังจากตอนนี้';

            return null;
        }
        if (! $balanceDue || $balanceDue < $depositDue) {
            $error = 'ระบุวันเวลาชำระส่วนที่เหลือ และต้องไม่ก่อนกำหนดชำระมัดจำ';

            return null;
        }
        if ($afterPayment && $balanceDue <= $now) {
            $error = 'กำหนดชำระส่วนที่เหลือต้องเป็นเวลาหลังจากตอนนี้';

            return null;
        }

        return ['mode' => 'deposit', 'amount' => $this->cents($amount), 'deposit_due' => $depositDue, 'balance_due' => $balanceDue];
    }

    /** Invoice columns for admin-set terms, checked against this booking's bill; a string when they do not fit. */
    private function terms_data($b, array $terms, $billCents)
    {
        $last = $b['start_date'].' 23:59:59';
        if ($terms['mode'] === 'full') {
            if ($terms['due'] > $last) {
                return 'กำหนดชำระต้องไม่เกินวันเดินทาง ('.thai_date($b['start_date']).')';
            }

            return ['deposit_enabled' => 0, 'deposit_amount' => '0.00', 'deposit_cutoff_days' => 0, 'payment_due_at' => $terms['due'], 'balance_due_at' => $terms['due']];
        }
        if ($terms['amount'] >= $billCents) {
            return 'ยอดมัดจำต้องน้อยกว่ายอดรวม ฿'.money($billCents / 100).' ถ้าจะเก็บครบในครั้งเดียวให้เลือก "ชำระเต็มจำนวน"';
        }
        if ($terms['balance_due'] > $last) {
            return 'กำหนดชำระส่วนที่เหลือต้องไม่เกินวันเดินทาง ('.thai_date($b['start_date']).')';
        }

        // deposit_cutoff_days 0: the dates the admin chose are the only limits on paying the deposit.
        return ['deposit_enabled' => 1, 'deposit_amount' => $this->decimal($terms['amount']), 'deposit_cutoff_days' => 0, 'payment_due_at' => $terms['deposit_due'], 'balance_due_at' => $terms['balance_due']];
    }

    private function terms_label(array $data, $billCents)
    {
        if (! $data['deposit_enabled']) {
            return 'ชำระเต็มจำนวน ฿'.money($billCents / 100).' ภายใน '.$data['payment_due_at'];
        }
        $deposit = $this->cents($data['deposit_amount']);

        return 'มัดจำ ฿'.money($deposit / 100).' ภายใน '.$data['payment_due_at'].' · ส่วนที่เหลือ ฿'.money(($billCents - $deposit) / 100).' ภายใน '.$data['balance_due_at'];
    }

    /** Staff who can be named as the sales person on a booking invoice. */
    public function sales_people()
    {
        return DB::table('admins')->where('is_active', 1)->orderBy('name')->get(['id', 'name'])->all();
    }

    /** Names another staff member as the sales person printed on the booking's invoice. */
    public function set_sales($id, $adminId)
    {
        $b = $this->lock($id);
        $invoice = $b ? $this->invoice($id) : null;
        if (! $invoice) {
            return $this->fail('ยังไม่ได้ออกใบแจ้งหนี้');
        }
        $admin = DB::table('admins')->where('id', (int) $adminId)->where('is_active', 1)->first();
        if (! $admin) {
            return $this->fail('ไม่พบผู้ดูแลที่เลือก หรือบัญชีถูกระงับ');
        }
        $this->soft(fn () => DB::table('invoices')->where('id', $invoice['id'])->update(['issued_by' => $admin['id']]));
        $this->event($id, 'เปลี่ยนเซลผู้ดูแลในใบแจ้งหนี้เป็น '.$admin['name'], session('admin_id') ?: null);

        return $this->finish();
    }

    /**
     * Replaces the payment terms of an issued invoice, before or after money came in, but not while a slip waits
     * for review. A transfer the customer started and has not sent a slip for is cancelled, as it was priced on the old terms.
     */
    public function set_terms($id, array $terms)
    {
        $b = $this->lock($id);
        if (! $b || $b['status'] !== 'confirmed' || $b['start_date'] < date('Y-m-d')) {
            return $this->fail('ตั้งเงื่อนไขชำระได้เฉพาะการจองที่ยืนยันแล้วและยังไม่ถึงวันเดินทาง');
        }
        $s = $this->state($b);
        if (! $s['invoice']) {
            return $this->fail('ยังไม่ได้ออกใบแจ้งหนี้');
        }
        if ($s['active'] && $s['active']['status'] === 'pending') {
            return $this->fail('มีสลิปรอตรวจ กรุณาตรวจสลิปก่อนแก้เงื่อนไขการชำระ');
        }
        $bill = $this->cents($s['invoice']['total_amount']);
        $data = $this->terms_data($b, $terms, $bill);
        if (is_string($data)) {
            return $this->fail($data);
        }
        $snapshot = json_decode($s['invoice']['snapshot'], true) ?: [];
        $snapshot['payment_terms'] = 'custom';
        $data['snapshot'] = json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        $this->soft(fn () => DB::table('invoices')->where('id', $s['invoice']['id'])->update($data));
        $this->soft(fn () => DB::table('payments')->where('booking_id', $id)->where('status', 'awaiting_upload')->update(['status' => 'expired']));
        $this->event($id, 'ตั้งเงื่อนไขชำระ: '.$this->terms_label($data, $bill), session('admin_id') ?: null);

        return $this->finish();
    }

    /**
     * Called within the existing booking transaction, after tour/departure/booking locks.
     * $terms (from posted_terms()) replaces the program's deposit rules. Returns an error string when they do not fit.
     */
    public function issue($b, $hours = 24, $terms = null)
    {
        if ($this->invoice($b['id'])) {
            return null;
        }
        $tour = DB::table('tours')->where('id', $b['tour_id'])->first();
        $dep = DB::table('departures')->where('id', $b['departure_id'])->first();
        $package = json_decode($b['package_snapshot'] ?? 'null', true);
        if ($package) {
            $dep = $package;
            $tour['deposit_per_person'] = $package['deposit_per_person'] ?? null;
        }
        $now = date('Y-m-d H:i:s');
        $departureEnd = $b['start_date'].' 23:59:59';
        $due = min(date('Y-m-d H:i:s', time() + $hours * 3600), $departureEnd);
        $balance = max($due, date('Y-m-d 23:59:59', strtotime($b['start_date'].' -'.(int) ($dep['balance_due_days'] ?? 14).' days')));
        $token = $b['access_token'] ?: bin2hex(random_bytes(32));
        $this->soft(fn () => DB::table('bookings')->where('id', $b['id'])->update(['access_token' => $token]));
        $deposit = min($this->cents($b['total_price']), $this->cents($tour['deposit_per_person'] ?? 0) * (int) $b['traveler_count']);
        $actor = session('admin_id') ?: null;
        $bill = $this->bill_total($b);
        $snapshot = ['booking' => $b, 'seller' => $this->account()];
        $invoice = ['booking_id' => $b['id'], 'reference' => 'INV-'.date('Ymd').'-'.str_pad($b['id'], 6, '0', STR_PAD_LEFT), 'total_amount' => $this->decimal($bill), 'deposit_amount' => $this->decimal($deposit), 'deposit_enabled' => ! empty($dep['deposit_enabled']) && $deposit > 0 ? 1 : 0, 'deposit_cutoff_days' => $dep['deposit_cutoff_days'] ?? 30, 'payment_due_at' => $due, 'balance_due_at' => $balance, 'issued_at' => $now, 'issued_by' => $actor];
        if ($terms) {
            $custom = $this->terms_data($b, $terms, $bill);
            if (is_string($custom)) {
                return $custom;
            }
            $invoice = $custom + $invoice;
            $snapshot['payment_terms'] = 'custom';
        }
        $invoice['snapshot'] = json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        $this->soft(fn () => DB::table('invoices')->insert($invoice));
        $this->event($b['id'], 'ออกใบแจ้งหนี้และเปิดรับการชำระเงิน'.($terms ? ' · '.$this->terms_label($invoice, $bill) : ''), $actor);

        return null;
    }

    public function state($b)
    {
        $invoice = $this->invoice($b['id']);
        $paid = $this->paid($b['id']);
        $remaining = max(0, $this->cents($invoice['total_amount'] ?? $b['total_price']) - $paid);
        $days = (int) (new DateTime('today'))->diff(new DateTime($b['start_date']))->format('%r%a');
        $deposit = $invoice && $invoice['deposit_enabled'] && $days >= (int) $invoice['deposit_cutoff_days'] && $paid === 0 && $this->cents($invoice['deposit_amount']) > 0 && $this->cents($invoice['deposit_amount']) < $remaining && $invoice['balance_due_at'] > date('Y-m-d H:i:s');
        $payments = DB::table('payments')->where('booking_id', $b['id'])->orderBy('id', 'DESC')->get()->all();
        $active = null;
        foreach ($payments as $p) {
            if ($p['status'] === 'pending' || ($p['status'] === 'awaiting_upload' && $p['expires_at'] >= date('Y-m-d H:i:s'))) {
                $active = $p;
                break;
            }
        }

        // A booking edited down after payment can hold more money than its bill: staff refund the difference.
        $overpaid = max(0, $paid - $this->cents($invoice['total_amount'] ?? $b['total_price']));

        return ['invoice' => $invoice, 'paid' => $paid, 'remaining' => $remaining, 'overpaid' => $overpaid, 'deposit_allowed' => $deposit, 'payments' => $payments, 'active' => $active, 'due' => $invoice ? ($paid > 0 ? $invoice['balance_due_at'] : $invoice['payment_due_at']) : null, 'events' => DB::table('booking_events')->where('booking_id', $b['id'])->orderBy('id', 'DESC')->get()->all()];
    }

    private function lock($id)
    {
        $this->begin();

        return DB::select('SELECT * FROM bookings WHERE id=? FOR UPDATE', [$id])[0] ?? null;
    }

    private function fail($message)
    {
        DB::rollBack();

        return $message;
    }

    private function finish()
    {
        if (! $this->trans_ok) {
            return $this->fail('บันทึกไม่สำเร็จ กรุณาลองใหม่');
        } DB::commit();

        return null;
    }

    public function start($id, $kind)
    {
        $b = $this->lock($id);
        if (! $b) {
            return $this->fail('ไม่พบการจอง');
        } $s = $this->state($b);
        if ($b['status'] !== 'confirmed' || ! $s['invoice'] || ! $s['remaining'] || $b['start_date'] < date('Y-m-d')) {
            return $this->fail('การจองนี้ยังไม่เปิดชำระเงินหรือไม่มียอดคงเหลือ');
        }
        if ($s['active']) {
            return $this->fail('มีรายการชำระที่กำลังดำเนินการอยู่');
        }
        if (! in_array($kind, ['deposit', 'full'], true) || ($kind === 'deposit' && ! $s['deposit_allowed'])) {
            return $this->fail('รอบนี้ไม่เข้าเงื่อนไขมัดจำ กรุณาชำระยอดคงเหลือเต็มจำนวน');
        }
        if ($s['due'] < date('Y-m-d H:i:s')) {
            return $this->fail('พ้นกำหนดชำระ กรุณาติดต่อทีมงานเพื่อตรวจสอบและขยายเวลา');
        }
        $account = $this->account();
        if (! $this->account_ready($account)) {
            return $this->fail('ทีมงานยังไม่ได้ตั้งค่าบัญชีรับเงิน กรุณาติดต่อทีมงาน');
        }
        $this->soft(fn () => DB::table('payments')->where('booking_id', $id)->where('status', 'awaiting_upload')->update(['status' => 'expired']));
        $expires = min($s['due'], date('Y-m-d H:i:s', time() + 86400));
        if ($kind === 'deposit') {
            $expires = min($expires, date('Y-m-d 23:59:59', strtotime($b['start_date'].' -'.(int) $s['invoice']['deposit_cutoff_days'].' days')));
        }
        $this->soft(fn () => DB::table('payments')->insert(['booking_id' => $id, 'reference' => 'PAY-'.strtoupper(bin2hex(random_bytes(8))), 'kind' => $kind, 'expected_amount' => $kind === 'deposit' ? $s['invoice']['deposit_amount'] : $this->decimal($s['remaining']), 'status' => 'awaiting_upload', 'account_snapshot' => json_encode($account, JSON_UNESCAPED_UNICODE), 'expires_at' => $expires, 'created_at' => date('Y-m-d H:i:s')]));
        $this->event($id, $kind === 'deposit' ? 'เริ่มรายการชำระมัดจำ' : 'เริ่มรายการชำระยอดคงเหลือ');

        return $this->finish();
    }

    public function cancel_attempt($id, $paymentId)
    {
        $b = $this->lock($id);
        $p = DB::table('payments')->where('booking_id', $id)->where('id', $paymentId)->first();
        if (! $b || ! $p || $p['status'] !== 'awaiting_upload') {
            return $this->fail('ยกเลิกได้เฉพาะรายการที่ยังไม่ได้ส่งสลิป');
        }
        $this->soft(fn () => DB::table('payments')->where('id', $p['id'])->update(['status' => 'cancelled']));
        $this->event($id, 'ยกเลิกรายการชำระที่ยังไม่ได้ส่งสลิป');

        return $this->finish();
    }

    /** The channel a payment must have used when its account offered only one, else null for the admin to pick. */
    public function only_channel(array $a)
    {
        $bank = ! empty($a['bank_name']) && ! empty($a['bank_account']);
        $promptpay = ! empty($a['promptpay_number']) || ! empty($a['payment_qr']);

        return $bank === $promptpay ? null : ($bank ? 'bank' : 'promptpay');
    }

    public function submit_slip($id, $paymentId, $amount, $file)
    {
        $b = $this->lock($id);
        $p = DB::table('payments')->where('booking_id', $id)->where('id', $paymentId)->first();
        if (! $b || $b['status'] !== 'confirmed' || ! $p || $p['status'] !== 'awaiting_upload') {
            return $this->fail('รายการนี้ไม่เปิดรับสลิปหรือส่งสลิปแล้ว');
        }
        // The customer sends only the amount and the slip. Uploads after expiry are still accepted:
        // the admin reads the transfer time and channel off the slip when approving (see review()).
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/D', $amount) || $this->cents($amount) <= 0 || $this->cents($amount) > $this->state($b)['remaining']) {
            return $this->fail('ยอดโอนต้องมากกว่า 0 และไม่เกินยอดคงเหลือ หากโอนเกินกรุณาติดต่อทีมงาน');
        }
        if (DB::table('payments')->where('slip_hash', $file['hash'])->whereIn('status', ['pending', 'approved'])->count()) {
            return $this->fail('ไฟล์สลิปนี้อยู่ระหว่างตรวจสอบหรือใช้ยืนยันแล้ว กรุณาติดต่อทีมงาน');
        }
        // A failed statement is not 1 affected row either: legacy read -1 from affected_rows() and took the same branch.
        $claimed = $this->soft(fn () => DB::affectingStatement('INSERT IGNORE INTO payment_slip_claims (slip_hash,payment_id) VALUES (?,?)', [$file['hash'], $p['id']]));
        if ($claimed !== 1) {
            return $this->fail('สลิปนี้มีรายการอื่นรับไว้แล้ว กรุณาติดต่อทีมงาน');
        }
        $this->soft(fn () => DB::table('payments')->where('id', $p['id'])->update(['status' => 'pending', 'reported_amount' => $amount, 'transferred_at' => null, 'channel' => $this->only_channel(json_decode($p['account_snapshot'], true) ?: []), 'submitted_at' => date('Y-m-d H:i:s'), 'slip_path' => $file['path'], 'slip_hash' => $file['hash']]));
        $this->event($id, 'ได้รับสลิปแล้ว รอทีมงานตรวจสอบ');

        return $this->finish();
    }

    /** What a payment pays for. Customers start "deposit" or "full" (the whole remaining amount); staff may also say "balance". */
    public static function payment_kinds()
    {
        return ['deposit' => 'มัดจำ', 'balance' => 'ส่วนที่เหลือ', 'full' => 'เต็มจำนวน'];
    }

    /** Ways money reaches us. Customers' slips are bank or PromptPay; staff may also record cash. */
    public static function payment_channels()
    {
        return ['bank' => 'บัญชีธนาคาร', 'promptpay' => 'PromptPay / QR', 'cash' => 'เงินสด'];
    }

    private function receipt_snapshot($id, array $s, array $p, array $data, $now)
    {
        return json_encode(['invoice' => json_decode($s['invoice']['snapshot'], true), 'invoice_reference' => $s['invoice']['reference'], 'charges' => $this->charges($id), 'bill_total' => $s['invoice']['total_amount'], 'payment_reference' => $p['reference'], 'kind' => $data['kind'] ?? $p['kind'], 'amount' => $p['reported_amount'], 'channel' => $data['channel'], 'transferred_at' => $data['transferred_at'], 'issued_at' => $now], JSON_UNESCAPED_UNICODE);
    }

    /** A transfer time typed as 'Y-m-d\TH:i', not in the future; returns 'Y-m-d H:i:s' or null. */
    private function transfer_time($input)
    {
        $time = is_string($input) ? DateTime::createFromFormat('!Y-m-d\TH:i', $input) : false;

        return $time && $time->format('Y-m-d\TH:i') === $input && $time->getTimestamp() <= time() + 300 ? $time->format('Y-m-d H:i:s') : null;
    }

    /**
     * Staff record money received outside the customer's slip flow (a slip sent over LINE, cash at the office).
     * $form: kind, amount, channel, transferred_at ('Y-m-d\TH:i'), note. $file: optional slip ['path','hash'].
     * $ack confirms an approved payment of the same amount is a different transfer.
     */
    public function record_payment($id, array $form, $file = null, $ack = false)
    {
        $b = $this->lock($id);
        if (! $b || $b['status'] !== 'confirmed') {
            return $this->fail('บันทึกรับเงินได้เฉพาะการจองที่ยืนยันแล้ว');
        }
        $s = $this->state($b);
        if (! $s['invoice']) {
            return $this->fail('ยังไม่ได้ออกใบแจ้งหนี้');
        }
        if ($s['active'] && $s['active']['status'] === 'pending') {
            return $this->fail('มีสลิปของลูกค้ารอตรวจอยู่ ('.$s['active']['reference'].') กรุณาตรวจสลิปนั้นก่อน อาจเป็นเงินก้อนเดียวกัน');
        }
        $kind = $form['kind'] ?? '';
        $amount = $form['amount'] ?? '';
        $channel = $form['channel'] ?? '';
        $note = $form['note'] ?? '';
        if (! isset(self::payment_kinds()[$kind])) {
            return $this->fail('เลือกว่ารับเงินนี้เป็นมัดจำ ส่วนที่เหลือ หรือเต็มจำนวน');
        }
        if (! is_string($amount) || ! preg_match('/^\d{1,12}(\.\d{1,2})?$/D', $amount) || $this->cents($amount) <= 0) {
            return $this->fail('ยอดรับเงินต้องเป็นตัวเลขมากกว่า 0 ทศนิยมไม่เกิน 2 ตำแหน่ง');
        }
        if ($this->cents($amount) > $s['remaining']) {
            return $this->fail('ยอดรับเงินเกินยอดคงเหลือ ฿'.money($s['remaining'] / 100));
        }
        if (! isset(self::payment_channels()[$channel])) {
            return $this->fail('เลือกช่องทางที่รับเงิน');
        }
        $transferred = $this->transfer_time($form['transferred_at'] ?? '');
        if (! $transferred) {
            return $this->fail('ระบุวันเวลาที่รับเงิน และต้องไม่เกินเวลาปัจจุบัน');
        }
        if (! is_string($note) || mb_strlen($note) > 1000) {
            return $this->fail('หมายเหตุยาวเกิน 1,000 ตัวอักษร');
        }
        foreach ($s['payments'] as $other) {
            if ($other['status'] === 'approved' && $this->cents($other['reported_amount']) === $this->cents($amount) && ! $ack) {
                return $this->fail('การจองนี้รับเงิน ฿'.money($other['reported_amount']).' ไปแล้ว ('.$other['reference'].') ถ้าเป็นเงินคนละก้อนจริง ให้ติ๊กยืนยันแล้วบันทึกอีกครั้ง');
            }
        }
        if ($file) {
            if (DB::table('payments')->where('slip_hash', $file['hash'])->whereIn('status', ['pending', 'approved'])->count()) {
                return $this->fail('ไฟล์สลิปนี้ใช้ยืนยันรับเงินไปแล้ว อาจเป็นเงินก้อนเดียวกัน');
            }
        }
        $actor = session('admin_id') ?: null;
        $now = date('Y-m-d H:i:s');
        $this->soft(fn () => DB::table('payments')->where('booking_id', $id)->where('status', 'awaiting_upload')->update(['status' => 'expired']));
        $p = ['booking_id' => $id, 'reference' => 'PAY-'.strtoupper(bin2hex(random_bytes(8))), 'kind' => $kind, 'expected_amount' => $amount, 'reported_amount' => $amount, 'status' => 'approved', 'account_snapshot' => json_encode($this->account(), JSON_UNESCAPED_UNICODE), 'expires_at' => $now, 'created_at' => $now, 'transferred_at' => $transferred, 'channel' => $channel, 'submitted_at' => $now, 'slip_path' => $file['path'] ?? null, 'slip_hash' => $file['hash'] ?? null, 'review_note' => trim($note), 'reviewed_by' => $actor, 'reviewed_at' => $now, 'recorded_by' => $actor];
        $p['id'] = $this->soft(fn () => DB::table('payments')->insertGetId($p));
        if (! $p['id']) {
            return $this->fail('บันทึกไม่สำเร็จ กรุณาลองใหม่');
        }
        if ($file) {
            $claimed = $this->soft(fn () => DB::affectingStatement('INSERT IGNORE INTO payment_slip_claims (slip_hash,payment_id) VALUES (?,?)', [$file['hash'], $p['id']]));
            if ($claimed !== 1) {
                return $this->fail('สลิปนี้มีรายการอื่นรับไว้แล้ว');
            }
        }
        $receipt = 'RCT-'.date('Ymd').'-'.str_pad($p['id'], 6, '0', STR_PAD_LEFT);
        $this->soft(fn () => DB::table('payments')->where('id', $p['id'])->update(['receipt_reference' => $receipt, 'receipt_snapshot' => $this->receipt_snapshot($id, $s, $p, ['kind' => $kind, 'channel' => $channel, 'transferred_at' => $transferred], $now)]));
        $this->event($id, 'ทีมงานบันทึกรับเงิน'.self::payment_kinds()[$kind].' ฿'.money($amount).' ('.self::payment_channels()[$channel].') และออกใบเสร็จ '.$receipt, $actor);

        return $this->finish();
    }

    /**
     * Undoes an approved payment: it stops counting toward the bill and its receipt is withdrawn. The row stays,
     * marked voided with who, when and why. Its slip is released so it can be checked against another payment.
     */
    public function void_payment($id, $paymentId, $reason)
    {
        $b = $this->lock($id);
        $p = DB::table('payments')->where('booking_id', $id)->where('id', $paymentId)->first();
        if (! $b || ! $p || $p['status'] !== 'approved') {
            return $this->fail('ยกเลิกได้เฉพาะรายการที่รับเงินแล้ว');
        }
        $reason = is_string($reason) ? trim($reason) : '';
        if ($reason === '' || mb_strlen($reason) > 500) {
            return $this->fail('กรุณาระบุเหตุผลที่ยกเลิกการรับเงิน (ไม่เกิน 500 ตัวอักษร)');
        }
        $actor = session('admin_id') ?: null;
        $this->soft(fn () => DB::table('payments')->where('id', $p['id'])->update(['status' => 'voided', 'voided_by' => $actor, 'voided_at' => date('Y-m-d H:i:s'), 'void_reason' => $reason]));
        $this->soft(fn () => DB::table('payment_slip_claims')->where('payment_id', $p['id'])->delete());
        $this->event($id, 'ยกเลิกการรับเงิน ฿'.money($p['reported_amount']).' และใบเสร็จ '.$p['receipt_reference'].' · เหตุผล: '.$reason, $actor);

        return $this->finish();
    }

    /**
     * Brings the issued invoice in line with an edited booking, inside the caller's transaction (booking locked).
     * The total follows the new bill; the invoice's booking copy, which the invoice page prints, is replaced.
     * Before anything was paid, a deposit taken from the program's per-person rule follows the new head count.
     */
    public function sync_invoice($id)
    {
        $invoice = $this->invoice($id);
        $b = DB::table('bookings')->where('id', $id)->first();
        if (! $invoice || ! $b) {
            return;
        }
        $snapshot = json_decode($invoice['snapshot'], true) ?: [];
        $snapshot['booking'] = $b;
        $bill = $this->bill_total($b);
        $data = ['total_amount' => $this->decimal($bill), 'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE)];
        if ($invoice['deposit_enabled'] && ($snapshot['payment_terms'] ?? '') !== 'custom' && $this->paid($id) === 0) {
            $package = json_decode($b['package_snapshot'] ?? 'null', true);
            $perPerson = $package ? ($package['deposit_per_person'] ?? 0) : DB::table('tours')->where('id', $b['tour_id'])->value('deposit_per_person');
            $data['deposit_amount'] = $this->decimal(min($bill, $this->cents($perPerson ?? 0) * (int) $b['traveler_count']));
        }
        $this->soft(fn () => DB::table('invoices')->where('id', $invoice['id'])->update($data));
        // A transfer the customer started was priced on the old bill.
        $this->soft(fn () => DB::table('payments')->where('booking_id', $id)->where('status', 'awaiting_upload')->update(['status' => 'expired']));
    }

    /** $transfer holds the channel and transfer time ('Y-m-d\TH:i') the admin read off the slip; required to approve. */
    public function review($id, $paymentId, $decision, $note, $ack = false, array $transfer = [])
    {
        $b = $this->lock($id);
        $p = DB::table('payments')->where('booking_id', $id)->where('id', $paymentId)->first();
        if (! $b || ! $p || $p['status'] !== 'pending') {
            return $this->fail('รายการนี้ตรวจสอบแล้วหรือยังไม่มีสลิป');
        }
        if (! in_array($decision, ['approve', 'reject'], true) || mb_strlen($note) > 1000 || ($decision === 'reject' && trim($note) === '')) {
            return $this->fail('กรุณาระบุผลตรวจสอบและเหตุผลเมื่อไม่ผ่าน');
        }
        $actor = session('admin_id') ?: null;
        $now = date('Y-m-d H:i:s');
        $data = ['status' => $decision === 'approve' ? 'approved' : 'rejected', 'review_note' => $note, 'reviewed_by' => $actor, 'reviewed_at' => $now];
        if ($decision === 'approve') {
            if ($b['status'] !== 'confirmed') {
                return $this->fail('ต้องยืนยันการจองก่อนอนุมัติสลิป');
            }
            $s = $this->state($b);
            if (! $s['invoice'] || $this->cents($p['reported_amount']) > $s['remaining']) {
                return $this->fail('ยอดรับเกินยอดคงเหลือ กรุณาตรวจสอบ');
            }
            if ($this->cents($p['reported_amount']) !== $this->cents($p['expected_amount']) && ! $ack) {
                return $this->fail('ยอดโอนไม่ตรงยอดเรียกเก็บ กรุณายืนยันว่าตรวจสอบยอดจริงแล้ว');
            }
            $channel = $transfer['channel'] ?? '';
            if (! in_array($channel, ['bank', 'promptpay'], true)) {
                return $this->fail('เลือกช่องทางที่ลูกค้าโอนตามสลิป');
            }
            $transferred = $this->transfer_time($transfer['transferred_at'] ?? '');
            if (! $transferred) {
                return $this->fail('ระบุวันเวลาโอนตามสลิป และต้องไม่เกินเวลาปัจจุบัน');
            }
            // Staff say what the money pays for; left out, the kind the customer chose stays.
            $kind = ($transfer['kind'] ?? '') !== '' ? $transfer['kind'] : $p['kind'];
            if (! isset(self::payment_kinds()[$kind])) {
                return $this->fail('เลือกว่ารับเงินนี้เป็นมัดจำ ส่วนที่เหลือ หรือเต็มจำนวน');
            }
            $data['kind'] = $kind;
            $data['channel'] = $channel;
            $data['transferred_at'] = $transferred;
            $data['receipt_reference'] = 'RCT-'.date('Ymd').'-'.str_pad($p['id'], 6, '0', STR_PAD_LEFT);
            $data['receipt_snapshot'] = $this->receipt_snapshot($id, $s, $p, $data, $now);
        }
        $this->soft(fn () => DB::table('payments')->where('id', $p['id'])->update($data));
        if ($decision === 'reject') {
            $this->soft(fn () => DB::table('payment_slip_claims')->where('payment_id', $p['id'])->delete());
        }
        $this->event($id, $decision === 'approve' ? 'ยืนยันรับเงิน'.self::payment_kinds()[$data['kind']].' ฿'.money($p['reported_amount']).' และออกใบเสร็จ '.$data['receipt_reference'] : 'สลิปไม่ผ่าน: '.$note, $actor);

        return $this->finish();
    }

    public function extend($id, $hours)
    {
        $b = $this->lock($id);
        $i = $this->invoice($id);
        if (! $b || $b['status'] !== 'confirmed' || ! $i || $hours < 1 || $hours > 720 || $b['start_date'] < date('Y-m-d')) {
            return $this->fail('ขยายเวลาได้ 1–720 ชั่วโมง สำหรับการจองที่ยืนยันและยังไม่เดินทาง');
        }
        $due = min(date('Y-m-d H:i:s', time() + $hours * 3600), $b['start_date'].' 23:59:59');
        $data = $this->paid($id) > 0 ? ['balance_due_at' => $due] : ['payment_due_at' => $due, 'balance_due_at' => max($i['balance_due_at'],$due)];
        $this->soft(fn () => DB::table('invoices')->where('id',$i['id'])->update($data));
        $this->event($id,'ปรับกำหนดชำระเป็น '.$due,session('admin_id') ?: null);

        return $this->finish();
    }
}
