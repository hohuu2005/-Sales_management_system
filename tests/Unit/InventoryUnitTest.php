<?php

namespace Tests\Unit;

use App\Models\Inventory;
use PHPUnit\Framework\TestCase;

/**
 * Unit Test cho logic nghiệp vụ Tồn kho (Inventory).
 * Khớp chính xác app/Models/Inventory.php: hasEnoughStock(int $req_qty) & deductStock(int $qty).
 */
class InventoryUnitTest extends TestCase
{
    /**
     * Happy Path: Số lượng khách mua nhỏ hơn tồn kho hiện tại -> Đủ hàng (true)
     */
    public function test_has_enough_stock_so_luong_nho_hon_ton_kho_tra_ve_true(): void
    {
        // Arrange
        $inventory = new Inventory;
        $inventory->current_stock = 50;
        $inventory->safety_stock = 10;

        // Act
        $result = $inventory->hasEnoughStock(20);

        // Assert
        $this->assertTrue($result);
    }

    /**
     * Boundary Test: Mua đúng bằng toàn bộ tồn kho -> Vẫn đủ hàng (true)
     */
    public function test_has_enough_stock_so_luong_bang_ton_kho_tra_ve_true(): void
    {
        // Arrange
        $inventory = new Inventory;
        $inventory->current_stock = 8;
        $inventory->safety_stock = 10;

        // Act
        $result = $inventory->hasEnoughStock(8);

        // Assert
        $this->assertTrue($result);
    }

    /**
     * Error/Boundary Path: Mua vượt quá tồn kho (VD: SP002 còn 8, mua 15) -> Chặn (false)
     */
    public function test_has_enough_stock_so_luong_vuot_ton_kho_tra_ve_false(): void
    {
        // Arrange
        $inventory = new Inventory;
        $inventory->current_stock = 8;
        $inventory->safety_stock = 10;

        // Act
        $result = $inventory->hasEnoughStock(15);

        // Assert
        $this->assertFalse($result);
    }

    /**
     * Boundary Test: Nhập số lượng mua <= 0 (0 hoặc số âm) -> Không hợp lệ (false)
     */
    public function test_has_enough_stock_so_luong_mua_bang_khong_hoac_am_tra_ve_false(): void
    {
        // Arrange
        $inventory = new Inventory;
        $inventory->current_stock = 50;

        // Act & Assert
        $this->assertFalse($inventory->hasEnoughStock(0));
        $this->assertFalse($inventory->hasEnoughStock(-5));
    }

    /**
     * Exception Test (giống Assert.Throws trong tài liệu hướng dẫn):
     * Trừ kho vượt quá số lượng tồn -> Phải ném ra ngoại lệ LoiBanHangException.
     */
    public function test_deduct_stock_vuot_qua_ton_kho_nem_ngoai_le_khong_du_ton_kho(): void
    {
        // Arrange
        $inventory = new Inventory;
        $inventory->current_stock = 8;

        // Assert (Kỳ vọng ném Exception trước khi gọi lệnh trừ kho DB)
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Sản phẩm không đủ tồn kho!');

        // Act
        $inventory->deductStock(15);
    }
}
