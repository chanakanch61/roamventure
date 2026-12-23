<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class BillingAdminController extends Controller
{
    protected function boot(): void
    {
        $this->require_admin();
    }

    public function review($id)
    {
        $this->post_only();
        $p = DB::table('payments')->where('id', (int) $id)->first();
        if (! $p) {
            show_404();
        }
        $note = request()->post('review_note');
        if (! is_string($note)) {
            show_error('ข้อมูลไม่ถูกต้อง', 400);
        }
        $transfer = [];
        foreach (['channel', 'transferred_at', 'kind'] as $key) {
            $value = request()->post($key);
            $transfer[$key] = is_string($value) ? $value : '';
        }
        $error = $this->billing->review($p['booking_id'], $p['id'], request()->post('decision'), $note, request()->post('ack_difference') === '1', $transfer);
        session()->flash($error ? 'error' : 'success', $error ?: 'บันทึกผลตรวจสลิปแล้ว');
        redirect_to(base_url().('admin/bookings/'.$p['booking_id']));
    }

    private function text(string $key): string
    {
        $v = request()->post($key);

        return is_string($v) ? trim($v) : '';
    }

    /** Corrects a booking: contact, head count, rooms, prices and travel date (TripRepository::edit_booking()). */
    public function edit_booking($id)
    {
        $booking = DB::table('bookings')->where('id', (int) $id)->first();
        if (! $booking) {
            show_404();
        }
        $private = ! empty($booking['package_snapshot']);
        $back = base_url().'admin/bookings/'.(int) $booking['id'].'/edit';
        if (request_method() === 'post') {
            $in = [];
            foreach (['customer_name', 'phone', 'email', 'line_id', 'note'] as $key) {
                $in[$key] = $this->text($key);
            }
            $number = fn (string $key) => str_replace([',', ' '], '', $this->text($key));
            $count = filter_var($this->text('traveler_count'), FILTER_VALIDATE_INT);
            $rooms = $this->trips->booking_rooms(request()->post());
            $price = $number('price_per_person');
            $supplement = $number('single_supplement') === '' ? '0' : $number('single_supplement');
            $error = '';
            if ($in['customer_name'] === '' || mb_strlen($in['customer_name']) > 120) {
                $error = 'กรอกชื่อผู้ติดต่อ (ไม่เกิน 120 ตัวอักษร)';
            } elseif (! preg_match('/^[0-9+() -]{8,25}$/', $in['phone'])) {
                $error = 'เบอร์โทรศัพท์ไม่ถูกต้อง';
            } elseif ($in['email'] !== '' && (mb_strlen($in['email']) > 190 || ! filter_var($in['email'], FILTER_VALIDATE_EMAIL))) {
                $error = 'อีเมลไม่ถูกต้อง';
            } elseif (mb_strlen($in['line_id']) > 100 || mb_strlen($in['note']) > 2000) {
                $error = 'LINE ID หรือรายละเอียดยาวเกินกำหนด';
            } elseif (! $count || $count < 1 || $count > 500) {
                $error = 'จำนวนผู้เดินทาง 1–500 ท่าน';
            } elseif (in_array(false, $rooms, true)) {
                $error = 'จำนวนห้องต้องเป็นจำนวนเต็ม 0–500';
            } elseif (! preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $price) || (float) $price <= 0) {
                $error = 'ราคาต่อท่านต้องมากกว่า 0 ทศนิยมไม่เกิน 2 ตำแหน่ง';
            } elseif (! preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $supplement)) {
                $error = 'ค่าพักเดี่ยวต่อห้องไม่ถูกต้อง';
            } elseif ($rooms['single'] > 0 && (float) $supplement <= 0 && request()->post('free_single') !== '1') {
                $error = 'มีห้องเดี่ยว กรุณาระบุค่าพักเดี่ยวต่อห้อง หรือติ๊กว่าไม่เก็บค่าพักเดี่ยว';
            } elseif (mb_strlen($this->text('edit_reason')) > 500) {
                $error = 'เหตุผลที่แก้ไขยาวเกิน 500 ตัวอักษร';
            }
            if ($private) {
                $start = $this->text('start_date');
                if (! $error && ! \App\Support\PrivatePackage::date($start)) {
                    $error = 'วันเดินทางไม่ถูกต้อง';
                }
                $in['start_date'] = $start;
            } else {
                $in['departure_id'] = filter_var($this->text('departure_id'), FILTER_VALIDATE_INT) ?: (int) $booking['departure_id'];
            }
            if (! $error) {
                $in += ['traveler_count' => $count, 'rooms' => $rooms, 'price_per_person' => (float) $price, 'single_supplement' => (float) $supplement];
                $error = $this->trips->edit_booking((int) $booking['id'], $in, $this->text('edit_reason'));
            }
            if ($error) {
                session()->flash('error', $error);
                session()->flash('booking_edit_old', request()->post());
                redirect_to($back);
            }
            session()->flash('success', 'บันทึกการแก้ไขการจองแล้ว');
            redirect_to(base_url().'admin/bookings/'.(int) $booking['id']);
        }
        $dep = $booking['departure_id'] ? $this->trips->departure($booking['departure_id']) : null;
        // Fixed tours: every dated period of the tour that has not left yet, plus the booking's own.
        $periods = [];
        if (! $private) {
            $rows = DB::table('departures')->where('tour_id', $booking['tour_id'])->whereNull('private_rates')->where('anytime', 0)
                ->where(fn ($q) => $q->where('start_date', '>=', date('Y-m-d'))->orWhere('id', (int) $booking['departure_id']))->orderBy('start_date')->pluck('id')->all();
            foreach ($rows as $depId) {
                $periods[] = $this->trips->departure($depId);
            }
        }
        $tour = DB::table('tours')->where('id', $booking['tour_id'])->first();

        return $this->render('admin/booking_edit', [
            'title' => 'แก้ไข '.$booking['reference'],
            'booking' => $booking,
            'departure' => $dep,
            'periods' => array_values(array_filter($periods)),
            'room_available' => $dep ? (bool) $dep['room_available'] : ($tour['nights'] > 0 && $tour['hotel_status'] !== 'none'),
            'rates' => $private && $dep ? (json_decode($dep['private_rates'] ?? '[]', true) ?: []) : [],
            'billing_state' => $this->billing->state($booking),
            'old' => session('booking_edit_old') ?: [],
        ], true);
    }

    /** Money staff received outside the slip flow, with what it pays for (deposit, balance, full). */
    public function record_payment($id)
    {
        $this->post_only();
        $booking = DB::table('bookings')->where('id', (int) $id)->first();
        if (! $booking) {
            show_404();
        }
        $form = [];
        foreach (['kind', 'channel', 'transferred_at', 'note'] as $key) {
            $form[$key] = $this->text($key);
        }
        $form['amount'] = str_replace([',', ' '], '', $this->text('amount'));
        $file = null;
        $error = null;
        if (! empty($_FILES['slip']['name'])) {
            $dir = base_path('storage/slips/');
            if (! is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
            $this->upload->initialize(['upload_path' => $dir, 'allowed_types' => 'jpg|jpeg|png', 'max_size' => 5120, 'max_width' => 8000, 'max_height' => 8000, 'encrypt_name' => true, 'file_ext_tolower' => true]);
            if (! $this->upload->do_upload('slip')) {
                $error = 'อัปโหลดสลิป JPG หรือ PNG ไม่เกิน 5 MB: '.strip_tags($this->upload->display_errors());
            } else {
                $f = $this->upload->data();
                if (! @getimagesize($f['full_path'])) {
                    @unlink($f['full_path']);
                    $error = 'สลิปต้องเป็นไฟล์รูปภาพ';
                } else {
                    $file = ['path' => 'storage/slips/'.$f['file_name'], 'hash' => hash_file('sha256', $f['full_path']), 'full' => $f['full_path']];
                }
            }
        }
        $error = $error ?: $this->billing->record_payment((int) $booking['id'], $form, $file, request()->post('ack_duplicate') === '1');
        if ($error && $file) {
            @unlink($file['full']);
        }
        if ($error) {
            session()->flash('record_old', $form);
        }
        session()->flash($error ? 'error' : 'success', $error ?: 'บันทึกรับเงินและออกใบเสร็จแล้ว');
        redirect_to(base_url().'admin/bookings/'.(int) $booking['id'].'#billing');
    }

    /** Undoes an approved payment and withdraws its receipt; the reason is kept in the booking's history. */
    public function void_payment($id)
    {
        $this->post_only();
        $p = DB::table('payments')->where('id', (int) $id)->first();
        if (! $p) {
            show_404();
        }
        $error = $this->billing->void_payment($p['booking_id'], $p['id'], $this->text('void_reason'));
        session()->flash($error ? 'error' : 'success', $error ?: 'ยกเลิกการรับเงิน '.$p['reference'].' และใบเสร็จ '.$p['receipt_reference'].' แล้ว');
        redirect_to(base_url().'admin/bookings/'.(int) $p['booking_id'].'#billing');
    }

    public function extend($id)
    {
        $this->post_only();
        $hours = filter_var(request()->post('hours'), FILTER_VALIDATE_INT);
        $error = $this->billing->extend((int) $id, $hours === false ? 0 : $hours);
        session()->flash($error ? 'error' : 'success', $error ?: 'ปรับกำหนดชำระแล้ว');
        redirect_to(base_url().('admin/bookings/'.(int) $id));
    }

    /** Changes the sales person printed on the booking's invoice. */
    public function sales($id)
    {
        $this->post_only();
        $adminId = filter_var(request()->post('sales_id'), FILTER_VALIDATE_INT);
        $error = $adminId ? $this->billing->set_sales((int) $id, $adminId) : 'เลือกเซลผู้ดูแล';
        session()->flash($error ? 'error' : 'success', $error ?: 'เปลี่ยนเซลผู้ดูแลแล้ว');
        redirect_to(base_url().('admin/bookings/'.(int) $id).'#billing');
    }

    /** Replaces the deposit / full-payment terms of an issued invoice the customer has not started paying. */
    public function terms($id)
    {
        $this->post_only();
        // After money came in, the deposit date is history and may be in the past.
        $terms = $this->billing->posted_terms(request()->post(), $error, $this->billing->paid((int) $id) > 0);
        if (! $error && ! $terms) {
            $error = 'เลือกเก็บมัดจำ หรือชำระเต็มจำนวน';
        }
        $error = $error ?: $this->billing->set_terms((int) $id, $terms);
        session()->flash($error ? 'error' : 'success', $error ?: 'บันทึกเงื่อนไขการชำระแล้ว');
        redirect_to(base_url().'admin/bookings/'.(int) $id.(request()->post('back') === 'edit' ? '/edit#payment-terms' : '#billing'));
    }

    /** Adds a line (visa fee, extra night ...) to the booking's own bill, paid through the booking's payment page. */
    public function add_charge($id)
    {
        $this->post_only();
        $text = function (string $key): string {
            $v = request()->post($key);

            return is_string($v) ? trim($v) : '';
        };
        $number = fn (string $key) => str_replace([',', ' '], '', $text($key));
        $description = $text('description');
        $unit = $text('unit');
        $qty = $number('qty');
        $price = $number('price');
        $hours = filter_var($text('hours'), FILTER_VALIDATE_INT);
        $error = '';
        if ($description === '' || mb_strlen($description) > 300 || mb_strlen($unit) > 30) {
            $error = 'กรุณากรอกชื่อรายการ (ไม่เกิน 300 ตัวอักษร) และหน่วยไม่เกิน 30 ตัวอักษร';
        } elseif (! is_numeric($qty) || (float) $qty <= 0 || (float) $qty > 99999) {
            $error = 'จำนวนต้องมากกว่า 0';
        } elseif (! is_numeric($price) || (float) $price <= 0 || (float) $price > 99999999) {
            $error = 'ราคาต่อหน่วยต้องมากกว่า 0';
        } elseif (! $hours || $hours < 1 || $hours > 720) {
            $error = 'กำหนดชำระ 1–720 ชั่วโมง';
        }
        if (! $error) {
            $qty = round((float) $qty, 2);
            $price = round((float) $price, 2);
            $error = $this->billing->add_charge((int) $id, ['description' => $description, 'qty' => $qty, 'unit' => $unit, 'price' => $price, 'amount' => round($qty * $price, 2)], $hours);
        }
        session()->flash($error ? 'error' : 'success', $error ?: 'เพิ่มค่าใช้จ่ายรวมในยอดการจองแล้ว ลูกค้าชำระผ่านหน้ารายละเอียดการจองได้ทันที');
        redirect_to(base_url().'admin/bookings/'.(int) $id.'#extra-charges');
    }

    public function remove_charge($id, $chargeId)
    {
        $this->post_only();
        $error = $this->billing->remove_charge((int) $id, (int) $chargeId);
        session()->flash($error ? 'error' : 'success', $error ?: 'ลบรายการค่าใช้จ่ายแล้ว');
        redirect_to(base_url().'admin/bookings/'.(int) $id.'#extra-charges');
    }

    public function settings()
    {
        $errors = [];
        if (request_method() === 'post') {
            $values = [];
            foreach (['company_address', 'company_tax_id', 'bank_name', 'bank_account', 'bank_holder', 'promptpay_number', 'signer_name', 'signer_company'] as $key) {
                $v = request()->post($key);
                if (! is_string($v) || mb_strlen($v) > 1000) {
                    $errors[] = 'ข้อมูลไม่ถูกต้องหรือยาวเกินกำหนด';
                } else {
                    $values[$key] = trim($v);
                }
            }
            if (! $errors && (! empty($values['bank_account']) || ! empty($values['promptpay_number']) || ! empty($_FILES['payment_qr']['name'])) && empty($values['bank_holder'])) {
                $errors[] = 'กรุณาระบุชื่อผู้รับเงิน';
            }
            if (! $errors && ! empty($_FILES['payment_qr']['name'])) {
                $this->upload->initialize(['upload_path' => base_path('public/uploads/'), 'allowed_types' => 'jpg|jpeg|png', 'max_size' => 5120, 'max_width' => 8000, 'max_height' => 8000, 'encrypt_name' => true, 'file_ext_tolower' => true]);
                if (! $this->upload->do_upload('payment_qr')) {
                    $errors[] = strip_tags($this->upload->display_errors());
                } else {
                    $f = $this->upload->data();
                    if (! @getimagesize($f['full_path'])) {
                        @unlink($f['full_path']);
                        $errors[] = 'QR ต้องเป็นรูปภาพ';
                    } else {
                        $values['payment_qr'] = 'public/uploads/'.$f['file_name'];
                    }
                }
            }
            // Company stamp printed beside the issuer's name on invoices, receipts and quotations. Transparent PNG works best.
            if (! $errors && ! empty($_FILES['company_stamp']['name'])) {
                $this->upload->initialize(['upload_path' => base_path('public/uploads/'), 'allowed_types' => 'jpg|jpeg|png', 'max_size' => 2048, 'max_width' => 4000, 'max_height' => 4000, 'encrypt_name' => true, 'file_ext_tolower' => true]);
                if (! $this->upload->do_upload('company_stamp')) {
                    $errors[] = strip_tags($this->upload->display_errors());
                } else {
                    $f = $this->upload->data();
                    if (! @getimagesize($f['full_path'])) {
                        @unlink($f['full_path']);
                        $errors[] = 'ตราประทับต้องเป็นรูปภาพ';
                    } else {
                        $values['company_stamp'] = 'public/uploads/'.$f['file_name'];
                    }
                }
            }
            if (! $errors) {
                if (request()->post('remove_qr') === '1' && empty($values['payment_qr'])) {
                    $values['payment_qr'] = '';
                }
                if (request()->post('remove_stamp') === '1' && empty($values['company_stamp'])) {
                    $values['company_stamp'] = '';
                }
                // In legacy production, with no transaction here, a failed write was ignored.
                foreach ($values as $k => $v) {
                    try {
                        DB::table('settings')->upsert([['setting_key' => $k, 'setting_value' => $v]], ['setting_key'], ['setting_key', 'setting_value']);
                    } catch (QueryException $e) {
                    }
                }
                session()->flash('success', 'บันทึกช่องทางรับชำระแล้ว');
                redirect_to(base_url().('admin/payment-settings'));
            }
        }

        return $this->render('admin/payment_settings', ['title' => 'ช่องทางรับชำระเงิน', 'errors' => $errors], true);
    }
}
