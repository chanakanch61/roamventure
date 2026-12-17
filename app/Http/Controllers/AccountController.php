<?php

namespace App\Http\Controllers;

use App\Support\Recaptcha;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Member accounts on the public site. Sign-up and sign-in are posted from the modal by script and answer
 * JSON; the account pages are ordinary pages behind a signed-in member.
 */
class AccountController extends Controller
{
    protected function boot(): void
    {
        set_header('Cache-Control: no-store, private');
        set_header('X-Robots-Tag: noindex, nofollow');
        if (! in_array($this->action, ['register', 'register_verify', 'register_resend', 'register_cancel', 'login', 'logout'], true) && ! $this->members->current()) {
            if ($this->wants_json()) {
                $this->json(['error' => 'กรุณาเข้าสู่ระบบ', 'login' => true], 401);
            }
            session()->flash('member_login', true);
            redirect_to(base_url());
        }
    }

    public function register()
    {
        $this->post_only();
        if ($this->members->current()) {
            $this->json(['ok' => true]);
        }
        if (request()->post('website')) {
            $this->json(['error' => 'ไม่สามารถสมัครสมาชิกได้'], 422);
        }
        // Checked before register(), which creates the account as soon as the fields are valid.
        if (! app(Recaptcha::class)->passes(request()->post('recaptcha_token'), 'register')) {
            $this->json(['error' => 'ระบบตรวจสอบความปลอดภัยไม่ผ่าน กรุณาลองอีกครั้ง'], 422);
        }
        $errors = $this->members->start_signup(request()->post());
        if ($errors) {
            $general = $errors[''] ?? '';
            unset($errors['']);
            $this->json(['error' => $general ?: 'กรุณาตรวจสอบข้อมูลอีกครั้ง', 'fields' => $errors], 422);
        }

        $this->json(['verify' => true] + $this->members->pending_signup());
    }

    public function register_verify()
    {
        $this->post_only();
        $error = $this->members->confirm_signup(request()->post('code'));
        if ($error) {
            // restart: nothing is waiting for a code any more, so the form must be filled in again.
            $this->json(['error' => $error, 'restart' => ! $this->members->current() && ! $this->members->pending_signup()], 422);
        }

        $this->json(['ok' => true]);
    }

    public function register_resend()
    {
        $this->post_only();
        $error = $this->members->resend_signup();
        if ($error) {
            $this->json(['error' => $error] + ($this->members->pending_signup() ?? []), 422);
        }

        $this->json(['sent' => true] + $this->members->pending_signup());
    }

    public function register_cancel()
    {
        $this->post_only();
        $this->members->cancel_signup();

        $this->json(['ok' => true]);
    }

    public function login()
    {
        $this->post_only();
        $error = $this->members->login(request()->post('email'), request()->post('password'));
        if ($error) {
            $this->json(['error' => $error], 422);
        }

        $this->json(['ok' => true]);
    }

    public function logout()
    {
        $this->post_only();
        $this->members->logout();
        redirect_to(base_url());
    }

    public function index()
    {
        redirect_to(base_url().'account/bookings');
    }

    public function bookings()
    {
        if (request_method() === 'post') {
            $error = $this->members->claim_booking(request()->post('reference'), request()->post('phone'));
            session()->flash($error ? 'error' : 'success', $error ?: 'เพิ่มการจองเข้าบัญชีแล้ว');
            if ($error) {
                session()->flash('claim_old', ['reference' => (string) request()->post('reference')]);
            }
            redirect_to(base_url().'account/bookings');
        }

        return $this->page('bookings', 'การจองของฉัน', ['bookings' => $this->members->bookings()]);
    }

    public function favorites()
    {
        return $this->page('favorites', 'รายการโปรด', $this->members->favorites());
    }

    public function favorite($tourId)
    {
        $this->post_only();
        $state = $this->members->toggle_favorite((int) $tourId);
        if ($state === null) {
            $this->json(['error' => 'ไม่พบโปรแกรมนี้'], 404);
        }

        $this->json(['favorite' => $state, 'count' => count($this->members->favorite_ids())]);
    }

    public function profile()
    {
        $errors = [];
        if (request_method() === 'post') {
            $errors = $this->members->update_profile(request()->post());
            if (! $errors) {
                session()->flash('success', 'บันทึกข้อมูลแล้ว');
                redirect_to(base_url().'account/profile');
            }
        }

        return $this->page('profile', 'ข้อมูลบัญชี', ['errors' => $errors, 'old' => array_intersect_key($errors ? request()->post() : $this->members->current(), array_flip(['name', 'phone', 'line_id']))]);
    }

    // Admin role only: the selected programs as one block of text for the clipboard.
    public function copy_programs()
    {
        $this->post_only();
        if (! $this->members->is_admin()) {
            $this->json(['error' => 'ไม่มีสิทธิ์ใช้งานส่วนนี้'], 403);
        }
        $ids = request()->post('ids');
        if (! is_array($ids) || ! $ids || count($ids) > 50 || array_filter($ids, fn ($id) => ! is_string($id) || ! ctype_digit($id))) {
            $this->json(['error' => 'เลือกโปรแกรม 1–50 รายการ'], 422);
        }
        // Ticked on the tour list, only for the programs being copied: tour id => departure ids for periods, and
        // tour id => 'departure id:position' for private package prices.
        $picks = [];
        foreach (['periods' => '/^\d+$/', 'rates' => '/^\d+:\d+$/'] as $field => $pattern) {
            $lists = request()->post($field);
            $picks[$field] = is_array($lists) ? array_intersect_key($lists, array_flip($ids)) : [];
            foreach ($picks[$field] as $list) {
                if (! is_array($list) || count($list) > 100 || array_filter($list, fn ($value) => ! is_string($value) || ! preg_match($pattern, $value))) {
                    $this->json(['error' => 'ข้อมูลที่เลือกไม่ถูกต้อง กรุณาเลือกใหม่'], 422);
                }
            }
        }
        $text = $this->members->copy_text($ids, $picks['periods'], $picks['rates']);
        if ($text === '') {
            $this->json(['error' => 'โปรแกรมที่เลือกปิดรับจองแล้ว'], 422);
        }

        $this->json(['text' => $text]);
    }

    private function page(string $tab, string $title, array $data)
    {
        return $this->render('account/'.$tab, $data + ['title' => $title, 'account_tab' => $tab, 'member_page' => true]);
    }

    private function wants_json(): bool
    {
        return str_contains((string) request()->header('Accept'), 'application/json');
    }

    private function json(array $body, int $status = 200): never
    {
        throw new HttpResponseException(response(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, ['Content-Type' => 'application/json; charset=UTF-8']));
    }
}
