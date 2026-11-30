<?php

declare(strict_types=1);

use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Controllers\Admin\DomainController as AdminDomainController;
use App\Controllers\Admin\LogController as AdminLogController;
use App\Controllers\Admin\MeetPointController as AdminMeetPointController;
use App\Controllers\Admin\ProductController as AdminProductController;
use App\Controllers\Admin\RefundController as AdminRefundController;
use App\Controllers\Admin\ReportController as AdminReportController;
use App\Controllers\Admin\SettingController as AdminSettingController;
use App\Controllers\Admin\TransactionController as AdminTransactionController;
use App\Controllers\Admin\UserController as AdminUserController;
use App\Controllers\Auth\ForgotPasswordController;
use App\Controllers\Auth\LoginController;
use App\Controllers\Auth\ProfileController;
use App\Controllers\Auth\RegisterController;
use App\Controllers\Auth\ResetPasswordController;
use App\Controllers\Auth\VerifyEmailController;
use App\Controllers\Chat\MessageController;
use App\Controllers\Chat\NotificationController;
use App\Controllers\Chat\RoomController;
use App\Controllers\Chat\StartController;
use App\Controllers\HistoryController;
use App\Controllers\HomeController;
use App\Controllers\MeetPointListController;
use App\Controllers\PageController;
use App\Controllers\Products\BrowseCategoryController;
use App\Controllers\Products\CategoryController;
use App\Controllers\Products\CreateController;
use App\Controllers\Products\EditController;
use App\Controllers\Products\FavoriteController;
use App\Controllers\Products\ListController;
use App\Controllers\Products\MyFavoritesController;
use App\Controllers\Products\MyProductController;
use App\Controllers\Products\ShowController;
use App\Controllers\Reports\MyReportController;
use App\Controllers\Reports\ReportController;
use App\Controllers\StyleguideController;
use App\Controllers\Transactions\ActionController as TransactionActionController;
use App\Controllers\Transactions\MyController as MyTransactionsController;
use App\Controllers\Transactions\PurchaseController;
use App\Controllers\Transactions\ReviewController;
use App\Controllers\Transactions\SandboxController;
use App\Controllers\Transactions\ShowController as TransactionController;
use App\Controllers\UserController;
use App\Controllers\Users\FollowController;
use App\Controllers\Users\FollowingController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;

/** @var App\Core\Router $router */

// Mọi request POST đều phải có CSRF token (thiếu hoặc sai token => HTTP 419)
$router->group(['middleware' => [CsrfMiddleware::class]], function ($router): void {
    $router->get('/', [HomeController::class, 'index']);

    // Trang kiểm thử giao diện, chỉ bật khi APP_ENV=local (kiểm tra ngay trong controller)
    $router->get('/_styleguide', [StyleguideController::class, 'index']);
    $router->get('/_styleguide/db', [StyleguideController::class, 'database']);
    $router->get('/_styleguide/admin', [StyleguideController::class, 'admin']);
    $router->post('/_styleguide/flash', [StyleguideController::class, 'flash']);

    // ---------------- Giai đoạn 1: tài khoản ----------------
    $router->group(['middleware' => [GuestMiddleware::class]], function ($router): void {
        $router->get('/register', [RegisterController::class, 'show']);
        $router->post('/register', [RegisterController::class, 'store']);

        $router->get('/login', [LoginController::class, 'show']);
        $router->post('/login', [LoginController::class, 'store']);

        $router->get('/verify-email', [VerifyEmailController::class, 'show']);
        $router->post('/verify-email/resend', [VerifyEmailController::class, 'resend']);

        $router->get('/forgot-password', [ForgotPasswordController::class, 'show']);
        $router->post('/forgot-password', [ForgotPasswordController::class, 'store']);

        $router->get('/reset-password', [ResetPasswordController::class, 'show']);
        $router->post('/reset-password', [ResetPasswordController::class, 'store']);
    });

    // Đăng xuất chỉ theo POST (kèm CSRF) để không bị trigger bởi link/preview của trình duyệt
    $router->post('/logout', [LoginController::class, 'logout'], [AuthMiddleware::class]);

    $router->group(['prefix' => '/profile', 'middleware' => [AuthMiddleware::class]], function ($router): void {
        $router->get('', [ProfileController::class, 'edit']);
        $router->post('', [ProfileController::class, 'update']);
        $router->post('/password', [ProfileController::class, 'updatePassword']);
    });

    // ---------------- Giai đoạn 2: đăng bán và quản lý bài đăng ----------------
    // Danh sách công khai (chỉ bài SELLING, view v_product_listing đã lọc) và bộ chọn danh mục 2 cấp
    $router->get('/products', [ListController::class, 'index']);
    $router->get('/categories/{id}/children', [CategoryController::class, 'children']);

    $router->group(['middleware' => [AuthMiddleware::class]], function ($router): void {
        $router->get('/products/create', [CreateController::class, 'show']);
        $router->post('/products/create', [CreateController::class, 'store']);

        // Sửa bài + quản lý ảnh. Quyền sở hữu kiểm tra ở Model/Service: bài của người khác => 403
        $router->get('/products/{id}/edit', [EditController::class, 'show']);
        $router->post('/products/{id}/edit', [EditController::class, 'update']);
        $router->post('/products/{id}/images', [EditController::class, 'storeImages']);
        $router->post('/products/{id}/images/{imageId}/primary', [EditController::class, 'setPrimary']);
        $router->post('/products/{id}/images/{imageId}/delete', [EditController::class, 'deleteImage']);

        // Tab trạng thái, gia hạn, ẩn/hiện lại, xóa
        $router->get('/my/products', [MyProductController::class, 'index']);
        $router->post('/my/products/{id}/hide', [MyProductController::class, 'hide']);
        $router->post('/my/products/{id}/show', [MyProductController::class, 'unhide']);
        $router->post('/my/products/{id}/renew', [MyProductController::class, 'renew']);
        $router->post('/my/products/{id}/delete', [MyProductController::class, 'destroy']);

        // ---------------- Giai đoạn 3: lưu yêu thích ----------------
        // Nút tim gửi POST; khách chưa đăng nhập bị AuthMiddleware đưa về /login?next=... rồi quay lại
        $router->get('/my/favorites', [MyFavoritesController::class, 'index']);
        $router->post('/products/{id}/favorite', [FavoriteController::class, 'toggle']);

        // ---------------- Giai đoạn 4: chat theo ngữ cảnh sản phẩm ----------------
        // Route có nhiều đoạn đặt trước /chat/{id} vì pattern {id} chỉ khớp một khúc URL.
        $router->post('/products/{id}/chat', [StartController::class, 'store']);
        $router->post('/chat/{id}/send', [MessageController::class, 'send']);
        $router->get('/chat/{id}/poll', [MessageController::class, 'poll']);
        $router->post('/chat/{id}/read', [MessageController::class, 'read']);
        $router->get('/notifications/count', [NotificationController::class, 'count']);
        $router->post('/notifications/read', [NotificationController::class, 'read']);
        $router->get('/notifications', [NotificationController::class, 'index']);

        // ---------------- Giai đoạn 5: giao dịch, điểm hẹn, thanh toán sandbox ----------------
        // Nút "Mua ngay" ở trang chi tiết bài đăng -> sp_request_purchase -> /transactions/{id}
        $router->post('/products/{id}/purchase', [PurchaseController::class, 'store']);

        $router->get('/my/transactions', [MyTransactionsController::class, 'index']);

        // Cổng sandbox đặt trước /transactions/{id} dù không trùng pattern, giữ đúng quy ước
        // "đường dẫn dài hơn khai báo trước" của file routes này.
        $router->get('/transactions/{id}/payment', [SandboxController::class, 'show']);
        $router->post('/transactions/{id}/payment', [SandboxController::class, 'pay']);

        // Mỗi hành động một route; quyền và máy trạng thái do sp_* + trigger quyết định
        $router->post('/transactions/{id}/confirm', [TransactionActionController::class, 'confirm']);
        $router->post('/transactions/{id}/reject', [TransactionActionController::class, 'reject']);
        $router->post('/transactions/{id}/terms', [TransactionActionController::class, 'terms']);
        $router->post('/transactions/{id}/start', [TransactionActionController::class, 'start']);
        $router->post('/transactions/{id}/handover', [TransactionActionController::class, 'handover']);
        $router->post('/transactions/{id}/cancel', [TransactionActionController::class, 'cancel']);

        $router->get('/transactions/{id}', [TransactionController::class, 'show']);

        // ---------------- Giai đoạn 6: đánh giá, báo cáo vi phạm, thông báo mở rộng ----------------
        // Đánh giá đi theo đơn; quyền, trạng thái COMPLETED và thời hạn do trg_reviews_bi kiểm.
        // Pattern {id} chỉ khớp một khúc URL nên không cần đặt route này trước /transactions/{id}.
        $router->post('/transactions/{id}/review', [ReviewController::class, 'store']);

        // Một route POST cho cả hai loại đối tượng; modal nào cũng gửi /reports kèm target_type
        $router->post('/reports', [ReportController::class, 'store']);
        $router->get('/my/reports', [MyReportController::class, 'index']);

        // Đánh dấu từng thông báo một (bấm vào dòng trên /notifications) rồi tới trang nghiệp vụ
        $router->post('/notifications/{id}/read', [NotificationController::class, 'readOne']);

        // Theo dõi người bán: không có sp_* cho bảng seller_follows nên tầng Model ghi trực tiếp,
        // trigger trg_follows_bi vẫn là cổng chặn cuối.
        $router->post('/users/{id}/follow', [FollowController::class, 'toggle']);
        $router->get('/my/following', [FollowingController::class, 'index']);

        // Lịch sử khám phá: view_history/search_history do sp_record_view/sp_log_search ghi, app chỉ đọc
        $router->get('/my/viewed', [HistoryController::class, 'viewed']);
        $router->get('/my/searches', [HistoryController::class, 'searches']);
    });

    // Danh sách hội thoại và phòng chat. Quyền thành viên kiểm tra trong ChatAccess:
    // người ngoài cuộc trò chuyện nhận 403 ngay cả khi biết id.
    $router->group(['middleware' => [AuthMiddleware::class]], function ($router): void {
        $router->get('/chat', [RoomController::class, 'index']);
        $router->get('/chat/{id}', [RoomController::class, 'show']);
    });

    // Trang chi tiết bài đăng. Đặt sau các route /products/... khác để /products/create
    // và /products/{id}/edit không bị pattern {id} chặn trước.
    $router->get('/products/{id}', [ShowController::class, 'show']);

    // ---------------- Trang công khai không cần đăng nhập ----------------
    // Danh mục đặt trước /categories/{id}/children theo cùng quy ước "đường dẫn dài hơn khai báo sau"
    // thực tế không xung đột vì pattern {id} chỉ khớp một khúc URL, nhưng giữ thứ tự cho dễ đọc.
    $router->get('/categories', [BrowseCategoryController::class, 'index']);
    $router->get('/meet-points', [MeetPointListController::class, 'index']);

    $router->get('/about', [PageController::class, 'about']);
    $router->get('/terms', [PageController::class, 'terms']);
    $router->get('/privacy', [PageController::class, 'privacy']);
    $router->get('/contact', [PageController::class, 'contact']);
    $router->get('/help/safety', [PageController::class, 'safety']);
    $router->get('/help/faq', [PageController::class, 'faq']);

    // ---------------- Giai đoạn 3: khám phá sản phẩm ----------------
    // Trang /products đã ở trên (bộ lọc + phân trang qua sp_search_products)

    // Hồ sơ công khai, ai cũng xem được (chỉ tài khoản ACTIVE xuất hiện trong view)
    $router->get('/users/{id}', [UserController::class, 'show']);

    $router->group(['prefix' => '/admin', 'middleware' => [AuthMiddleware::class, AdminMiddleware::class]], function ($router): void {
        $router->get('', [DashboardController::class, 'index']);

        // Giai đoạn 7: route không có {id} phải khai báo trước để pattern {id} không chặn trước.
        $router->get('/users/export', [AdminUserController::class, 'export']);
        $router->get('/users/{id}', [AdminUserController::class, 'show']);
        $router->post('/users/{id}/lock', [AdminUserController::class, 'lock']);
        $router->post('/users/{id}/unlock', [AdminUserController::class, 'unlock']);

        $router->get('/products/export', [AdminProductController::class, 'export']);
        $router->get('/products/{id}', [AdminProductController::class, 'show']);
        $router->post('/products/{id}/hide', [AdminProductController::class, 'hide']);
        $router->post('/products/{id}/unhide', [AdminProductController::class, 'unhide']);

        $router->post('/categories/reorder', [AdminCategoryController::class, 'reorder']);
        $router->post('/categories/{id}/delete', [AdminCategoryController::class, 'destroy']);

        $router->get('/transactions/export', [AdminTransactionController::class, 'export']);

        $router->get('/reports/export', [AdminReportController::class, 'export']);
        $router->get('/logs/export', [AdminLogController::class, 'export']);

        // Các route danh sách đặt sau /{id} vì prefix '/admin' đã khớp trước nên không xung đột
        // với route công khai /users/{id} và /products/{id} của site người dùng.
        $router->get('/users', [AdminUserController::class, 'index']);
        $router->get('/products', [AdminProductController::class, 'index']);
        $router->get('/categories', [AdminCategoryController::class, 'index']);
        $router->post('/categories', [AdminCategoryController::class, 'store']);
        $router->post('/categories/{id}', [AdminCategoryController::class, 'update']);

        $router->post('/domains/{id}/delete', [AdminDomainController::class, 'destroy']);
        $router->get('/domains', [AdminDomainController::class, 'index']);
        $router->post('/domains', [AdminDomainController::class, 'store']);
        $router->post('/domains/{id}', [AdminDomainController::class, 'update']);

        $router->post('/meet-points/{id}/delete', [AdminMeetPointController::class, 'destroy']);
        $router->get('/meet-points', [AdminMeetPointController::class, 'index']);
        $router->post('/meet-points', [AdminMeetPointController::class, 'store']);
        $router->post('/meet-points/{id}', [AdminMeetPointController::class, 'update']);

        $router->get('/transactions/{id}', [AdminTransactionController::class, 'show']);
        $router->get('/transactions', [AdminTransactionController::class, 'index']);

        $router->post('/refunds/{paymentId}/refund', [AdminRefundController::class, 'refund']);
        $router->get('/refunds', [AdminRefundController::class, 'index']);

        $router->post('/reports/{id}/start', [AdminReportController::class, 'start']);
        $router->post('/reports/{id}/resolve', [AdminReportController::class, 'resolve']);
        $router->get('/reports/{id}', [AdminReportController::class, 'show']);
        $router->get('/reports', [AdminReportController::class, 'index']);

        $router->get('/logs', [AdminLogController::class, 'index']);

        $router->post('/settings', [AdminSettingController::class, 'update']);
        $router->get('/settings', [AdminSettingController::class, 'index']);
    });
});
