<?php

namespace Tests\Unit;

use App\Models\Order;
use PHPUnit\Framework\TestCase;

/**
 * Unit Test cho logic tính tiền thừa đơn hàng POS (Order::calculateChange).
 * Khớp chính xác chữ ký hàm: calculateChange(float $paid): float trong app/Models/Order.php.
 * Tuân thủ cấu trúc AAA (Arrange - Act - Assert) và quy ước đặt tên của Khoa.
 */
class OrderUnitTest extends TestCase
{
    /**
     * Happy Path (CASH): Tổng đơn 404.000đ, khách đưa 500.000đ -> Tiền thừa 96.000đ
     */
    public function test_calculate_change_tien_mat_khach_dua_du_tra_ve_tien_thua_chinh_xac(): void
    {
        // Arrange
        $order = new Order;
        $order->payment_method = 'CASH';
        $order->total_amount = 404000;

        // Act
        $change = $order->calculateChange(500000);

        // Assert
        $this->assertEquals(96000, $change);
    }

    /**
     * Happy Path (VIETQR): Chuyển khoản khớp đúng 404.000đ -> Tiền thừa bằng 0
     */
    public function test_calculate_change_chuyen_khoan_viet_q_r_tra_ve_khong(): void
    {
        // Arrange
        $order = new Order;
        $order->payment_method = 'VIETQR';
        $order->total_amount = 404000;

        // Act
        $change = $order->calculateChange(404000);

        // Assert
        $this->assertEquals(0, $change);
    }

    /**
     * Boundary Test: Khách đưa tiền mặt vừa đủ tổng đơn -> Tiền thừa bằng 0
     */
    public function test_calculate_change_tien_mat_vua_du_tong_don_tra_ve_khong(): void
    {
        // Arrange
        $order = new Order;
        $order->payment_method = 'CASH';
        $order->total_amount = 199000;

        // Act
        $change = $order->calculateChange(199000);

        // Assert
        $this->assertEquals(0, $change);
    }

    /**
     * Boundary/Error Path: Khách đưa thiếu tiền (300.000đ < 404.000đ)
     * Hàm dùng max(0, $paid - $total_amount) nên trả về 0, không trả về số âm.
     */
    public function test_calculate_change_khach_dua_thieu_tien_tra_ve_khong_khong_am(): void
    {
        // Arrange
        $order = new Order;
        $order->payment_method = 'CASH';
        $order->total_amount = 404000;

        // Act
        $change = $order->calculateChange(300000);

        // Assert
        $this->assertEquals(0, $change);
    }
}
