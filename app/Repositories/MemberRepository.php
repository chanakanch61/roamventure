<?php

namespace App\Repositories;

use App\Support\CustomerMail;
use App\Support\PrivatePackage;
use App\Support\ResolvesServices;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Customer accounts on the public site. Signed-in state lives in the session as member_id plus a fingerprint
 * of the password hash, so changing the password signs out every other session on its next request.
 */
class MemberRepository
{
    use ResolvesServices;

    public const ROLES = ['member' => 'สมาชิก', 'admin' => 'แอดมิน'];

    /**
     * Line between programs in copied text. 30 dashes is about 150–180px in phone chat fonts, inside the
     * ~220px a chat bubble leaves on a 360px-wide screen, so it never wraps even with a larger font size.
     */
    private const COPY_DIVIDER = '------------------------------';
    // Starts each service level line in copied private package prices.
    private const LEVEL_PREFIX = 'แพ็กเกจ : ';

    /** Seconds a sign-up code stays valid. */
    private const CODE_TTL = 600;

    /** Seconds before another code may be sent for the same sign-up. */
    private const RESEND_AFTER = 60;

    /** Wrong guesses allowed per code. */
    private const CODE_ATTEMPTS = 5;

    /** Codes sent per email within an hour. */
    private const SENDS_PER_SIGNUP = 5;

    /** Sign-ups started per IP within an hour. */
    private const SIGNUPS_PER_HOUR = 10;

    private $identity;

    private $loaded = false;

    private $favoriteIds;

    public function current()
    {
        if (! $this->loaded) {
            $this->loaded = true;
            $id = (int) session('member_id');
            $row = $id ? DB::table('members')->where('id', $id)->where('is_active', 1)->first() : null;
            $this->identity = $row && hash_equals(hash('sha256', $row['password_hash']), (string) session('member_auth')) ? $row : null;
            if ($id && ! $this->identity) {
                session()->forget(['member_id', 'member_auth']);
            }
        }

        return $this->identity;
    }

    public function is_admin(): bool
    {
        return ($this->current()['role'] ?? '') === 'admin';
    }

    /**
     * Sign-up step 1: validates the form, keeps it in member_signups and emails a one-time code. Nothing is
     * created in members until confirm_signup(). Returns field => message errors, or ['' => message] for a
     * problem not tied to one field; empty once the code is on its way.
     */
    public function start_signup(array $input): array
    {
        $errors = [];
        $name = $this->text($input['name'] ?? null);
        $email = mb_strtolower($this->text($input['email'] ?? null));
        $phone = $this->text($input['phone'] ?? null);
        $password = $input['password'] ?? null;
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'กรุณาใส่ชื่อไม่เกิน 120 ตัวอักษร';
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['email'] = 'กรุณาใส่อีเมลที่ถูกต้อง';
        }
        if (! preg_match('/^[0-9+() -]{8,25}$/D', $phone)) {
            $errors['phone'] = 'กรุณาใส่เบอร์โทรศัพท์ 8–25 หลัก';
        }
        $errors += $this->password_errors($password, $input['password_confirm'] ?? null);
        if (($input['consent'] ?? null) !== '1') {
            $errors['consent'] = 'กรุณายอมรับนโยบายการใช้ข้อมูลส่วนบุคคล';
        }
        if (! isset($errors['email']) && DB::table('members')->where('email', $email)->exists()) {
            $errors['email'] = 'อีเมลนี้มีบัญชีอยู่แล้ว กรุณาเข้าสู่ระบบ';
        }
        if ($errors) {
            return $errors;
        }
        $existing = DB::table('member_signups')->where('email', $email)->first();
        $wait = $existing ? $this->resend_wait($existing) : 0;
        if ($wait > 0) {
            return ['' => 'เพิ่งส่งรหัสไปที่อีเมลนี้ กรุณารอ '.$wait.' วินาทีแล้วลองใหม่'];
        }
        $now = time();
        // A new sign-up keeps the send count of one started in the last hour, so starting over cannot reset it.
        $recent = $existing && strtotime($existing['created_at']) > $now - 3600;
        if ($recent && (int) $existing['sends'] >= self::SENDS_PER_SIGNUP) {
            return ['' => 'ส่งรหัสไปที่อีเมลนี้ครบจำนวนแล้ว กรุณารอ 1 ชั่วโมงแล้วลองใหม่'];
        }
        // Caps how many inboxes one visitor can make us email, on top of reCAPTCHA.
        $key = 'signup:'.request()->ip();
        if (DB::table('login_attempts')->where('ip', $key)->where('attempted_at', '>=', date('Y-m-d H:i:s', $now - 3600))->count() >= self::SIGNUPS_PER_HOUR) {
            return ['' => 'ส่งรหัสยืนยันหลายครั้งเกินไป กรุณารอ 1 ชั่วโมง'];
        }
        $code = $this->new_code();
        DB::table('member_signups')->updateOrInsert(['email' => $email], [
            'name' => $name, 'phone' => $phone, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'code_hash' => $this->code_hash($email, $code), 'attempts' => 0,
            'sends' => $recent ? (int) $existing['sends'] + 1 : 1,
            'expires_at' => date('Y-m-d H:i:s', $now + self::CODE_TTL), 'last_sent_at' => date('Y-m-d H:i:s', $now),
            'created_at' => $recent ? $existing['created_at'] : date('Y-m-d H:i:s', $now),
        ]);
        if (! app(CustomerMail::class)->signup_code($email, $name, $code, $this->trips->settings())) {
            DB::table('member_signups')->where('email', $email)->delete();

            return ['' => 'ส่งอีเมลไม่สำเร็จ กรุณาตรวจสอบอีเมลหรือลองใหม่อีกครั้ง'];
        }
        // Counted only once an email has gone out: a mail outage on our side should not use up visitors' quota.
        DB::table('login_attempts')->insert(['ip' => $key, 'attempted_at' => date('Y-m-d H:i:s', $now)]);
        session()->put('signup_email', $email);

        return [];
    }

    /** The sign-up waiting for a code in this browser, if it is still open. */
    public function pending_signup(): ?array
    {
        $row = $this->signup_row();

        return $row ? ['email' => $row['email'], 'resend_in' => $this->resend_wait($row)] : null;
    }

    /** Returns an error message, or '' once a new code is sent. */
    public function resend_signup(): string
    {
        $row = $this->signup_row();
        if (! $row) {
            return 'การสมัครหมดอายุ กรุณากรอกข้อมูลสมัครใหม่';
        }
        if ((int) $row['sends'] >= self::SENDS_PER_SIGNUP) {
            return 'ส่งรหัสครบจำนวนแล้ว กรุณารอ 1 ชั่วโมงแล้วสมัครใหม่';
        }
        $wait = $this->resend_wait($row);
        if ($wait > 0) {
            return 'กรุณารอ '.$wait.' วินาทีก่อนขอรหัสใหม่';
        }
        $code = $this->new_code();
        $now = time();
        DB::table('member_signups')->where('id', $row['id'])->update(['code_hash' => $this->code_hash($row['email'], $code), 'attempts' => 0, 'sends' => (int) $row['sends'] + 1, 'expires_at' => date('Y-m-d H:i:s', $now + self::CODE_TTL), 'last_sent_at' => date('Y-m-d H:i:s', $now)]);
        if (! app(CustomerMail::class)->signup_code($row['email'], $row['name'], $code, $this->trips->settings())) {
            return 'ส่งอีเมลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
        }

        return '';
    }

    /** Sign-up step 2: returns an error message, or '' once the account exists and is signed in. */
    public function confirm_signup($code): string
    {
        $row = $this->signup_row();
        if (! $row) {
            return 'การสมัครหมดอายุ กรุณากรอกข้อมูลสมัครใหม่';
        }
        if ($row['expires_at'] < date('Y-m-d H:i:s')) {
            return 'รหัสหมดอายุแล้ว กรุณากดส่งรหัสใหม่';
        }
        $code = is_string($code) ? preg_replace('/\s+/', '', $code) : '';
        if (! preg_match('/^\d{6}$/D', $code) || ! hash_equals($row['code_hash'], $this->code_hash($row['email'], $code))) {
            $attempts = (int) $row['attempts'] + 1;
            $update = ['attempts' => $attempts];
            if ($attempts >= self::CODE_ATTEMPTS) {
                // Ends this code; resends are capped too, so guessing never gets unlimited tries.
                $update['expires_at'] = date('Y-m-d H:i:s', time() - 1);
            }
            DB::table('member_signups')->where('id', $row['id'])->update($update);

            return $attempts >= self::CODE_ATTEMPTS ? 'กรอกรหัสผิดเกินกำหนด กรุณากดส่งรหัสใหม่' : 'รหัสไม่ถูกต้อง (เหลืออีก '.(self::CODE_ATTEMPTS - $attempts).' ครั้ง)';
        }
        $now = date('Y-m-d H:i:s');
        try {
            $id = DB::transaction(function () use ($row, $now) {
                DB::table('member_signups')->where('id', $row['id'])->delete();

                return DB::table('members')->insertGetId(['name' => $row['name'], 'email' => $row['email'], 'phone' => $row['phone'], 'line_id' => '', 'password_hash' => $row['password_hash'], 'role' => 'member', 'is_active' => 1, 'email_verified_at' => $now, 'last_login_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            });
        } catch (QueryException $e) {
            // The same email finished signing up in another browser first.
            return 'อีเมลนี้มีบัญชีอยู่แล้ว กรุณาเข้าสู่ระบบ';
        }
        session()->forget('signup_email');
        $this->sign_in(DB::table('members')->where('id', $id)->first());

        return '';
    }

    /** "Use another email": forgets this browser's pending sign-up (the row expires on its own). */
    public function cancel_signup(): void
    {
        session()->forget('signup_email');
    }

    /** Returns an error message, or an empty string once signed in. */
    public function login($email, $password): string
    {
        $key = 'member:'.request()->ip();
        $since = date('Y-m-d H:i:s', time() - 900);
        if (DB::table('login_attempts')->where('ip', $key)->where('attempted_at', '>=', $since)->count() >= 8) {
            return 'ลองเข้าสู่ระบบหลายครั้งเกินไป กรุณารอ 15 นาที';
        }
        $member = is_string($email) ? DB::table('members')->where('email', mb_strtolower(trim($email)))->first() : null;
        $valid = $member && is_string($password) && strlen($password) <= 72 && password_verify($password, $member['password_hash']);
        if (! $valid) {
            DB::table('login_attempts')->insert(['ip' => $key, 'attempted_at' => date('Y-m-d H:i:s')]);

            return 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
        }
        if (! $member['is_active']) {
            return 'บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อทีมงาน';
        }
        DB::table('login_attempts')->where('ip', $key)->delete();
        DB::table('members')->where('id', $member['id'])->update(['last_login_at' => date('Y-m-d H:i:s')]);
        $this->sign_in($member);

        return '';
    }

    public function logout(): void
    {
        session()->forget(['member_id', 'member_auth']);
        session()->regenerate(true);
        $this->loaded = false;
    }

    /** Returns field => message errors; empty when saved. */
    public function update_profile(array $input): array
    {
        $member = $this->current();
        $errors = [];
        $name = $this->text($input['name'] ?? null);
        $phone = $this->text($input['phone'] ?? null);
        $line = $this->text($input['line_id'] ?? null);
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'กรุณาใส่ชื่อไม่เกิน 120 ตัวอักษร';
        }
        if (! preg_match('/^[0-9+() -]{8,25}$/D', $phone)) {
            $errors['phone'] = 'กรุณาใส่เบอร์โทรศัพท์ 8–25 หลัก';
        }
        if (mb_strlen($line) > 100) {
            $errors['line_id'] = 'LINE ID ยาวเกิน 100 ตัวอักษร';
        }
        $data = ['name' => $name, 'phone' => $phone, 'line_id' => $line, 'updated_at' => date('Y-m-d H:i:s')];
        $newPassword = $input['new_password'] ?? '';
        if ($newPassword !== '' && $newPassword !== null) {
            $current = $input['current_password'] ?? null;
            if (! is_string($current) || ! password_verify($current, $member['password_hash'])) {
                $errors['current_password'] = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
            }
            foreach ($this->password_errors($newPassword, $input['password_confirm'] ?? null) as $field => $message) {
                $errors[$field === 'password' ? 'new_password' : $field] = $message;
            }
            if (! $errors) {
                $data['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
            }
        }
        if ($errors) {
            return $errors;
        }
        DB::table('members')->where('id', $member['id'])->update($data);
        if (isset($data['password_hash'])) {
            // Keep this session; others fail the fingerprint check on their next request.
            $this->sign_in(DB::table('members')->where('id', $member['id'])->first());
        }
        $this->loaded = false;

        return [];
    }

    public function favorite_ids(): array
    {
        if ($this->favoriteIds === null) {
            $member = $this->current();
            $this->favoriteIds = $member ? array_map('intval', array_column(DB::table('member_favorites')->where('member_id', $member['id'])->get()->all(), 'tour_id')) : [];
        }

        return $this->favoriteIds;
    }

    public function is_favorite($tourId): bool
    {
        return in_array((int) $tourId, $this->favorite_ids(), true);
    }

    /** Returns the new state, or null when the tour cannot be saved. */
    public function toggle_favorite(int $tourId): ?bool
    {
        $member = $this->current();
        if (! DB::table('tours')->where('id', $tourId)->where('status', 'published')->exists()) {
            // An archived favorite may still be removed.
            if (! DB::table('member_favorites')->where('member_id', $member['id'])->where('tour_id', $tourId)->exists()) {
                return null;
            }
        }
        $this->favoriteIds = null;
        if (DB::table('member_favorites')->where('member_id', $member['id'])->where('tour_id', $tourId)->delete()) {
            return false;
        }
        DB::table('member_favorites')->insertOrIgnore(['member_id' => $member['id'], 'tour_id' => $tourId, 'created_at' => date('Y-m-d H:i:s')]);

        return true;
    }

    /** Favorite tours as listing cards (newest favorite first), plus ones no longer on sale. */
    public function favorites(): array
    {
        $member = $this->current();
        $order = array_column(DB::table('member_favorites')->where('member_id', $member['id'])->orderBy('created_at', 'DESC')->get()->all(), 'tour_id');
        if (! $order) {
            return ['cards' => [], 'closed' => []];
        }
        $cards = $this->published_cards($order);
        $closed = DB::table('tours')->whereIn('id', array_diff($order, array_column($cards, 'id')))->get(['id', 'code', 'title', 'cover', 'status'])->all();

        return ['cards' => $cards, 'closed' => $closed];
    }

    public function bookings(): array
    {
        $member = $this->current();

        return DB::table('bookings as b')
            ->selectRaw("b.*, t.code tour_code, t.cover tour_cover, i.total_amount invoice_total, (SELECT COALESCE(SUM(p.reported_amount),0) FROM payments p WHERE p.booking_id=b.id AND p.status='approved') paid_amount, (SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.id AND p.status='pending') pending_slips")
            ->leftJoin('tours as t', 't.id', '=', 'b.tour_id')
            ->leftJoin('invoices as i', 'i.booking_id', '=', 'b.id')
            ->where('b.member_id', $member['id'])
            ->orderBy('b.id', 'DESC')->get()->all();
    }

    /**
     * Attaches a guest booking when the reference and the phone given on it both match. Email alone is not
     * proof of ownership, since sign-up does not verify addresses.
     */
    public function claim_booking($reference, $phone): string
    {
        $member = $this->current();
        $key = 'claim:'.request()->ip();
        $since = date('Y-m-d H:i:s', time() - 900);
        if (DB::table('login_attempts')->where('ip', $key)->where('attempted_at', '>=', $since)->count() >= 8) {
            return 'ลองหลายครั้งเกินไป กรุณารอ 15 นาที';
        }
        $digits = fn ($v) => preg_replace('/\D+/', '', (string) $v);
        $booking = is_string($reference) ? DB::table('bookings')->where('reference', strtoupper(trim($reference)))->first() : null;
        if (! $booking || ! is_string($phone) || $digits($phone) === '' || ! hash_equals($digits($booking['phone']), $digits($phone))) {
            DB::table('login_attempts')->insert(['ip' => $key, 'attempted_at' => date('Y-m-d H:i:s')]);

            return 'ไม่พบการจองที่ตรงกับเลขอ้างอิงและเบอร์โทรศัพท์นี้';
        }
        if ((int) $booking['member_id'] === (int) $member['id']) {
            return 'การจองนี้อยู่ในบัญชีของคุณแล้ว';
        }
        if ($booking['member_id']) {
            return 'การจองนี้ผูกกับบัญชีอื่นแล้ว กรุณาติดต่อทีมงาน';
        }
        DB::table('bookings')->where('id', $booking['id'])->whereNull('member_id')->update(['member_id' => $member['id']]);
        $this->billing->event($booking['id'], 'ลูกค้าเพิ่มการจองเข้าบัญชีสมาชิก');

        return '';
    }

    /**
     * Plain text for the selected published programs, in the order given, ready to paste into a chat. A program
     * with private package prices ticked on the tour list ($rates: tour id => 'departure id:position') lists just
     * those; otherwise one with periods ticked ($periods: tour id => departure ids) lists just those, with today's
     * price and seats. When nothing ticked can still be booked it falls back to the summary.
     */
    public function copy_text(array $ids, array $periods = [], array $rates = []): string
    {
        $blocks = [];
        foreach ($this->published_cards($ids) as $tour) {
            $rateBlock = isset($rates[$tour['id']]) ? $this->picked_rates_text($tour, $rates[$tour['id']]) : '';
            if ($rateBlock !== '') {
                $blocks[] = $rateBlock;

                continue;
            }
            $copy = isset($periods[$tour['id']]) ? $this->periods_copy($tour, $tour['card_periods']) : [];
            $picked = $copy ? array_intersect_key($copy['lines'], array_flip(array_map('intval', $periods[$tour['id']]))) : [];
            if ($picked) {
                $blocks[] = implode("\n", [$copy['head'], ...array_values($picked), $copy['link']]);

                continue;
            }
            $blocks[] = implode("\n", [
                // Titles already say how many days and nights.
                'รหัส '.$tour['code'].' '.$tour['title'],
                $tour['min_price'] ? 'ราคาเริ่มต้น ฿'.money($tour['min_price']).' / ท่าน' : 'ราคา: สอบถามทีมงาน',
                $this->period_text($tour),
                base_url().'tours/'.rawurlencode($tour['code']),
            ]);
        }

        // Sized to stay on one line in a chat bubble on a narrow phone (see COPY_DIVIDER).
        return implode("\n".self::COPY_DIVIDER."\n", $blocks);
    }

    /**
     * Picked private package prices of one listing() row, grouped by period: the heading, each service level (cheapest
     * first, as on the card) with its picked group sizes, then the link. '' when none of the keys still exist.
     */
    private function picked_rates_text(array $tour, array $keys): string
    {
        $wanted = [];
        foreach ($keys as $key) {
            [$periodId, $position] = array_map('intval', explode(':', $key));
            $wanted[$periodId][$position] = true;
        }
        $parts = [];
        foreach ($tour['card_periods'] as $period) {
            if (empty($wanted[$period['id']])) {
                continue;
            }
            $levels = $picked = [];
            foreach (json_decode($period['private_rates'] ?? '[]', true) ?: [] as $position => $rate) {
                $levels[$rate['level']]['rates'][] = $rate;
                if (isset($wanted[$period['id']][$position])) {
                    $picked[$rate['level']][] = $rate;
                }
            }
            if (! $picked) {
                continue;
            }
            uksort($picked, fn ($a, $b) => min(array_column($levels[$a]['rates'], 'price')) <=> min(array_column($levels[$b]['rates'], 'price')));
            $lines = [$this->private_rate_head($tour, $period)];
            foreach ($picked as $level => $list) {
                usort($list, fn ($a, $b) => $a['min'] <=> $b['min']);
                $lines[] = self::LEVEL_PREFIX.$level;
                foreach ($list as $rate) {
                    $lines[] = $this->private_rate_line($rate);
                }
            }
            $parts[] = implode("\n", $lines);
        }

        return $parts ? implode("\n", $parts)."\n".base_url().'tours/'.rawurlencode($tour['code']) : '';
    }

    // Heading of a picked_rates_text() period. The picked prices are listed, so there is no starting price line.
    private function private_rate_head(array $tour, array $period): string
    {
        return implode("\n", [
            'รหัส '.$tour['code'].' '.$tour['title'],
            (\App\Support\PrivatePackage::anytime($period) ? 'เดินทางได้ทุกวัน' : 'ช่วงเดินทาง: '.thai_date($period['start_date']).' – '.thai_date($period['end_date'])).' · กรุ๊ปส่วนตัว ราคาตามจำนวนผู้เดินทาง',
        ]);
    }

    // "2-3 ท่าน ราคา 9,500 บาท/ท่าน"
    private function private_rate_line(array $rate): string
    {
        $size = (int) $rate['min'] === (int) $rate['max'] ? (int) $rate['min'] : (int) $rate['min'].'-'.(int) $rate['max'];

        return $size.' ท่าน '.$this->price_text($rate['price'], $rate['regular'] ?? null);
    }

    // "ราคา 8,900 บาท/ท่าน", or with a discount "ราคาปกติ 9,500 บาท / 💥ลดเหลือ 8,550 บาท/ท่าน".
    private function price_text($price, $regular, string $label = 'ราคา'): string
    {
        return $regular !== null && (float) $regular > (float) $price + 0.004
            ? 'ราคาปกติ '.money($regular).' บาท / 💥ลดเหลือ '.money($price).' บาท/ท่าน'
            : $label.' '.money($price).' บาท/ท่าน';
    }

    /**
     * Chat text parts for picked periods (copy_text joins 'head', the picked 'lines', keyed by period id, and 'link');
     * the tour list and program page also tick only the periods that have a line. A line has the price per person, and the seats left on
     * scheduled tours. Full rounds are left out; [] when nothing can be booked.
     */
    public function periods_copy(array $tour, array $periods): array
    {
        $private = $tour['program_type'] === 'private';
        $lines = [];
        foreach ($periods as $period) {
            if (! $private && (int) $period['seats_available'] < 1) {
                continue;
            }
            $lines[(int) $period['id']] = $this->period_range($period).' '.$this->price_text($period['price_per_person'], $period['regular_price'] ?? null, $private ? 'ราคาเริ่มต้น' : 'ราคา')
                .($private ? '' : ' ว่าง '.(int) $period['seats_available'].' ที่นั่ง');
        }
        if (! $lines) {
            return [];
        }

        return [
            'head' => implode("\n", [
                'รหัส '.$tour['code'].' '.$tour['title'],
                $private ? 'ช่วงเดินทาง · กรุ๊ปส่วนตัว ราคาตามจำนวนผู้เดินทาง' : 'พีเรียดเดินทาง',
            ]),
            'lines' => $lines,
            'link' => base_url().'tours/'.rawurlencode($tour['code']),
        ];
    }

    // Same wording as the period chips (partials/card_period_row).
    private function period_range(array $period): string
    {
        if (\App\Support\PrivatePackage::anytime($period)) {
            return 'เดินทางได้ทุกวัน';
        }
        $end = thai_date($period['end_date']);
        if ($period['start_date'] === $period['end_date']) {
            return $end;
        }

        return substr($period['start_date'], 0, 7) === substr($period['end_date'], 0, 7)
            ? (int) substr($period['start_date'], 8).'-'.$end
            : thai_date($period['start_date']).' - '.$end;
    }

    // Members list for /admin/members.
    /**
     * Staff-created account (walk-in or phone customer): skips the email code, so email_verified_at stays
     * null until the member proves the address some other way. Returns [errors, new id]; errors are
     * field => message, or ['' => message] when the insert itself fails.
     */
    public function create_by_admin(array $input): array
    {
        $errors = [];
        $name = $this->text($input['name'] ?? null);
        $email = mb_strtolower($this->text($input['email'] ?? null));
        $phone = $this->text($input['phone'] ?? null);
        $lineId = $this->text($input['line_id'] ?? null);
        $role = $input['role'] ?? null;
        $active = $input['is_active'] ?? null;
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'กรุณาใส่ชื่อไม่เกิน 120 ตัวอักษร';
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['email'] = 'กรุณาใส่อีเมลที่ถูกต้อง';
        }
        if (! preg_match('/^[0-9+() -]{8,25}$/D', $phone)) {
            $errors['phone'] = 'กรุณาใส่เบอร์โทรศัพท์ 8–25 หลัก';
        }
        if (mb_strlen($lineId) > 100) {
            $errors['line_id'] = 'LINE ID ยาวเกินไป';
        }
        if (! is_string($role) || ! isset(self::ROLES[$role])) {
            $errors['role'] = 'กรุณาเลือกบทบาท';
        }
        if (! in_array($active, ['0', '1'], true)) {
            $errors['is_active'] = 'กรุณาเลือกสถานะบัญชี';
        }
        $errors += $this->password_errors($input['password'] ?? null, $input['password_confirm'] ?? null);
        if (! isset($errors['email']) && DB::table('members')->where('email', $email)->exists()) {
            $errors['email'] = 'อีเมลนี้มีบัญชีอยู่แล้ว';
        }
        if ($errors) {
            return [$errors, 0];
        }
        $now = date('Y-m-d H:i:s');
        try {
            $id = DB::table('members')->insertGetId(['name' => $name, 'email' => $email, 'phone' => $phone, 'line_id' => $lineId, 'password_hash' => password_hash($input['password'], PASSWORD_DEFAULT), 'role' => $role, 'is_active' => (int) $active, 'email_verified_at' => null, 'last_login_at' => null, 'created_at' => $now, 'updated_at' => $now]);
        } catch (QueryException $e) {
            // Unique email: someone signed up with it between the check and the insert.
            return [['email' => 'อีเมลนี้มีบัญชีอยู่แล้ว'], 0];
        }
        // A pending self sign-up for the same address could otherwise still complete and hit the unique key.
        DB::table('member_signups')->where('email', $email)->delete();

        return [[], (int) $id];
    }

    /**
     * Staff sets a new password (customer forgot it, or asked by phone). Returns field => message errors,
     * empty once saved. The new hash no longer matches the session fingerprint, so current() signs the
     * member out everywhere on their next request.
     */
    public function set_password_by_admin(int $id, $password, $confirm): array
    {
        $errors = $this->password_errors($password, $confirm);
        if (! $errors) {
            DB::table('members')->where('id', $id)->update(['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => date('Y-m-d H:i:s')]);
        }

        return $errors;
    }

    public function search($q, $role)
    {
        $query = DB::table('members as m')->selectRaw('m.*, (SELECT COUNT(*) FROM bookings b WHERE b.member_id=m.id) booking_count, (SELECT COUNT(*) FROM member_favorites f WHERE f.member_id=m.id) favorite_count');
        if (is_string($q) && trim($q) !== '') {
            $like = '%'.addcslashes(trim($q), '%_\\').'%';
            $query->where(fn ($w) => $w->where('m.name', 'like', $like)->orWhere('m.email', 'like', $like)->orWhere('m.phone', 'like', $like));
        }
        if (is_string($role) && isset(self::ROLES[$role])) {
            $query->where('m.role', $role);
        }

        return $query->orderBy('m.id', 'DESC')->limit(500)->get()->all();
    }

    private function sign_in($member): void
    {
        session()->regenerate(true);
        session()->put(['member_id' => $member['id'], 'member_auth' => hash('sha256', $member['password_hash'])]);
        $this->loaded = false;
        $this->favoriteIds = null;
    }

    private function published_cards(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $byId = [];
        foreach ($this->trips->listing() as $tour) {
            $byId[(int) $tour['id']] = $tour;
        }

        return array_values(array_filter(array_map(fn ($id) => $byId[$id] ?? null, $ids)));
    }

    private function period_text($tour): string
    {
        $periods = $tour['card_periods'] ?? [];
        if (! $periods) {
            return 'รอบเดินทาง: สอบถามทีมงาน';
        }
        if ($tour['program_type'] === 'private') {
            $mix = private_period_mix($periods);
            if ($mix['anytime']) {
                return 'เดินทางได้ทุกวัน · กรุ๊ปส่วนตัว ราคาตามจำนวนผู้เดินทาง';
            }
            $ranges = array_map(fn ($p) => thai_date($p['start_date']).' – '.thai_date($p['end_date']), array_slice($periods, 0, 3));

            return 'ช่วงเดินทาง: '.implode(', ', $ranges).(count($periods) > 3 ? ' และอีก '.(count($periods) - 3).' ช่วง' : '');
        }
        $open = array_values(array_filter($periods, fn ($p) => (int) $p['seats_available'] > 0));
        if (! $open) {
            return 'รอบเดินทาง: เต็มทุกรอบ สอบถามทีมงาน';
        }
        $dates = array_map(fn ($p) => thai_date($p['start_date']), array_slice($open, 0, 4));

        return 'รอบเดินทาง: '.implode(', ', $dates).(count($open) > 4 ? ' และอีก '.(count($open) - 4).' รอบ' : '');
    }

    private function signup_row()
    {
        $email = session('signup_email');

        return is_string($email) ? DB::table('member_signups')->where('email', $email)->first() : null;
    }

    private function resend_wait($row): int
    {
        return max(0, strtotime($row['last_sent_at']) + self::RESEND_AFTER - time());
    }

    private function new_code(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    // Keyed by the app key, so a leaked table row cannot be checked against all million codes offline.
    private function code_hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email."\0".$code, (string) config('app.key'));
    }

    private function password_errors($password, $confirm): array
    {
        if (! is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
            return ['password' => 'รหัสผ่านต้องยาว 8–72 ตัวอักษร'];
        }
        if (! is_string($confirm) || ! hash_equals($password, $confirm)) {
            return ['password_confirm' => 'ยืนยันรหัสผ่านไม่ตรงกัน'];
        }

        return [];
    }

    private function text($value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
