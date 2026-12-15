<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Integration Test kiểm thử Xác thực (Authentication) & Phân quyền RBAC (Authorization).
 * Chạy trên In-Memory Database (SQLite :memory:) để độc lập với CSDL thật sims_db.
 * Kiểm chứng đầy đủ cả 2 chiều: ĐƯỢC PHÉP (200 OK) và BỊ TỪ CHỐI (302 / 403 Forbidden).
 */
class RbacAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Hàm tiện ích tạo User mẫu trong bộ nhớ test (tránh lặp code ở Arrange).
     */
    private function createTestUser(string $role, string $code, string $username): User
    {
        return User::forceCreate([
            'employee_code' => $code,
            'username' => $username,
            'password_hash' => Hash::make('12345678'),
            'full_name' => 'Nhan vien '.$role,
            'email' => strtolower($username).'@sims.vn',
            'phone' => '0901000000',
            'role' => $role,
            'work_shift' => 'Ca Sang',
            'is_active' => true,
        ]);
    }

    /**
     * 1. Authentication Test: Chưa đăng nhập truy cập trang Quản lý nhân sự -> Chuyển hướng về /login
     */
    public function test_chua_dang_nhap_truy_cap_quan_ly_nhan_su_chuyen_huong_ve_login(): void
    {
        // Act
        $response = $this->get('/users');

        // Assert
        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    /**
     * 2. RBAC Denied Test: Vai trò SALES truy cập Quản lý nhân sự (/users) -> 403 Forbidden
     */
    public function test_sales_truy_cap_quan_ly_nhan_su_tra_ve403_forbidden(): void
    {
        // Arrange
        $sales = $this->createTestUser('SALES', 'BH901', 'sales_rbac_1');

        // Act
        $response = $this->actingAs($sales)->get('/users');

        // Assert
        $response->assertStatus(403);
    }

    /**
     * 3. RBAC Denied Test: Vai trò SALES truy cập Báo cáo doanh thu (/reports/revenue) -> 403 Forbidden
     */
    public function test_sales_truy_cap_bao_cao_doanh_thu_tra_ve403_forbidden(): void
    {
        // Arrange
        $sales = $this->createTestUser('SALES', 'BH902', 'sales_rbac_2');

        // Act
        $response = $this->actingAs($sales)->get('/reports/revenue');

        // Assert
        $response->assertStatus(403);
    }

    /**
     * 4. RBAC Denied Test: Vai trò STOCKKEEPER truy cập Quầy bán hàng (/pos) -> 403 Forbidden
     */
    public function test_stockkeeper_truy_cap_quay_po_s_tra_ve403_forbidden(): void
    {
        // Arrange
        $stockkeeper = $this->createTestUser('STOCKKEEPER', 'TK901', 'stock_rbac_1');

        // Act
        $response = $this->actingAs($stockkeeper)->get('/pos');

        // Assert
        $response->assertStatus(403);
    }

    /**
     * 5. RBAC Denied Test: Vai trò STOCKKEEPER truy cập Quản lý nhân sự (/users) -> 403 Forbidden
     */
    public function test_stockkeeper_truy_cap_quan_ly_nhan_su_tra_ve403_forbidden(): void
    {
        // Arrange
        $stockkeeper = $this->createTestUser('STOCKKEEPER', 'TK902', 'stock_rbac_2');

        // Act
        $response = $this->actingAs($stockkeeper)->get('/users');

        // Assert
        $response->assertStatus(403);
    }

    /**
     * 6. RBAC Allowed Test: ADMIN đi qua Middleware CheckRole('ADMIN') -> Được phép (200 OK)
     */
    public function test_admin_truy_cap_phan_he_admin_duoc_phep200_ok(): void
    {
        // Arrange
        Route::middleware(['web', 'auth', CheckRole::class.':ADMIN'])
            ->get('/_test-rbac/admin-only', fn () => response('ADMIN_ACCESS_GRANTED', 200));

        $admin = $this->createTestUser('ADMIN', 'NV901', 'admin_rbac_1');

        // Act
        $response = $this->actingAs($admin)->get('/_test-rbac/admin-only');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('ADMIN_ACCESS_GRANTED');
    }

    /**
     * 7. RBAC Multi-Role Test: Quyền dùng chung ADMIN,STOCKKEEPER (như Báo cáo tồn kho)
     * -> STOCKKEEPER được phép (200 OK), SALES bị từ chối (403 Forbidden)
     */
    public function test_check_role_nhieu_vai_tro_stockkeeper_duoc_phep_sales_bi_tu_choi(): void
    {
        // Arrange
        Route::middleware(['web', 'auth', CheckRole::class.':ADMIN,STOCKKEEPER'])
            ->get('/_test-rbac/inventory-alert', fn () => response('INVENTORY_REPORT_OK', 200));

        $stockkeeper = $this->createTestUser('STOCKKEEPER', 'TK903', 'stock_rbac_3');
        $sales = $this->createTestUser('SALES', 'BH903', 'sales_rbac_3');

        // Act & Assert 1: STOCKKEEPER được phép truy cập
        $this->actingAs($stockkeeper)
            ->get('/_test-rbac/inventory-alert')
            ->assertStatus(200)
            ->assertSee('INVENTORY_REPORT_OK');

        // Act & Assert 2: SALES bị chặn 403 Forbidden
        $this->actingAs($sales)
            ->get('/_test-rbac/inventory-alert')
            ->assertStatus(403);
    }
}
