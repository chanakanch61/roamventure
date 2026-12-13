<?php

namespace App\Http\Controllers;

use App\Repositories\MemberRepository;
use Illuminate\Support\Facades\DB;

/** Staff view of public-site member accounts: role (member/admin) and whether the account may sign in. */
class MembersAdminController extends Controller
{
    protected function boot(): void
    {
        $this->require_admin();
    }

    public function index()
    {
        $q = request()->query('q');
        $q = is_string($q) ? mb_substr(trim($q), 0, 100) : '';
        $role = request()->query('role');
        $role = is_string($role) && isset(MemberRepository::ROLES[$role]) ? $role : '';

        return $this->render('admin/members', ['title' => 'สมาชิกเว็บไซต์', 'members' => $this->members->search($q, $role), 'q' => $q, 'role' => $role], true);
    }

    /** Manual account for a customer who booked by phone or walk-in and has not signed up on the site. */
    public function create()
    {
        $errors = [];
        $old = ['name' => '', 'email' => '', 'phone' => '', 'line_id' => '', 'role' => 'member', 'is_active' => '1'];
        if (request_method() === 'post') {
            $input = request()->post();
            [$errors, $id] = $this->members->create_by_admin(is_array($input) ? $input : []);
            if (! $errors) {
                session()->flash('success', 'สร้างบัญชีสมาชิกแล้ว');
                redirect_to(base_url().'admin/members/'.$id);
            }
            foreach ($old as $key => $value) {
                $old[$key] = is_string($input[$key] ?? null) ? $input[$key] : $value;
            }
        }

        return $this->render('admin/member_create', ['title' => 'เพิ่มสมาชิก', 'errors' => $errors, 'old' => $old], true);
    }

    public function edit($id)
    {
        $member = DB::table('members')->where('id', (int) $id)->first();
        if (! $member) {
            show_404();
        }
        $error = '';
        $passwordErrors = [];
        if (request_method() === 'post' && request()->post('action') === 'password') {
            $passwordErrors = $this->members->set_password_by_admin((int) $member['id'], request()->post('password'), request()->post('password_confirm'));
            if (! $passwordErrors) {
                session()->flash('success', 'เปลี่ยนรหัสผ่านแล้ว สมาชิกจะต้องเข้าสู่ระบบใหม่ด้วยรหัสผ่านนี้');
                redirect_to(base_url().'admin/members/'.(int) $member['id']);
            }
        } elseif (request_method() === 'post') {
            $role = request()->post('role');
            $active = request()->post('is_active');
            if (! is_string($role) || ! isset(MemberRepository::ROLES[$role]) || ! in_array($active, ['0', '1'], true)) {
                $error = 'ข้อมูลไม่ถูกต้อง';
            } else {
                // A changed password_hash is not needed to cut off a disabled account: current() rechecks is_active.
                DB::table('members')->where('id', $member['id'])->update(['role' => $role, 'is_active' => (int) $active, 'updated_at' => date('Y-m-d H:i:s')]);
                session()->flash('success', 'บันทึกข้อมูลสมาชิกแล้ว');
                redirect_to(base_url().'admin/members/'.(int) $member['id']);
            }
        }
        $bookings = DB::table('bookings')->selectRaw("bookings.*, (SELECT COUNT(*) FROM payments p WHERE p.booking_id=bookings.id AND p.status='pending') pending_slips, (SELECT COALESCE(SUM(p.reported_amount),0) FROM payments p WHERE p.booking_id=bookings.id AND p.status='approved') paid_amount")->where('member_id', $member['id'])->orderBy('id', 'DESC')->get()->all();

        return $this->render('admin/member_form', ['title' => $member['name'], 'member' => $member, 'bookings' => $bookings, 'error' => $error, 'passwordErrors' => $passwordErrors], true);
    }
}
