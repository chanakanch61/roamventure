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
        foreach (['channel', 'transferred_at'] as $key) {
            $value = request()->post($key);
            $transfer[$key] = is_string($value) ? $value : '';
        }
        $error = $this->billing->review($p['booking_id'], $p['id'], request()->post('decision'), $note, request()->post('ack_difference') === '1', $transfer);
        session()->flash($error ? 'error' : 'success', $error ?: 'บันทึกผลตรวจสลิปแล้ว');
        redirect_to(base_url().('admin/bookings/'.$p['booking_id']));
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
        $terms = $this->billing->posted_terms(request()->post(), $error);
        if (! $error && ! $terms) {
            $error = 'เลือกเก็บมัดจำ หรือชำระเต็มจำนวน';
        }
        $error = $error ?: $this->billing->set_terms((int) $id, $terms);
        session()->flash($error ? 'error' : 'success', $error ?: 'บันทึกเงื่อนไขการชำระแล้ว');
        redirect_to(base_url().('admin/bookings/'.(int) $id).'#billing');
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
