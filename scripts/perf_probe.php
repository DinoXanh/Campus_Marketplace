<?php

declare(strict_types=1);

/**
 * Do hieu neng (Giai doan 8): so query moi trang, thoi gian phan hoi, EXPLAIN cac cau lenh
 * danh sach/tim kiem, va kiem tra N+1 bang cach so sanh so query giua trang co 12 ket qua
 * voi trang cung kieu nhung 0 ket qua.
 *
 * Chay:  C:/xampp/php/php.exe scripts/perf_probe.php  [so_lan_lap_lai]
 * Khong ghi du lieu nghiep vu; chi doc va do chi so SHOW GLOBAL STATUS LIKE 'Questions'.
 */

const BASE_URL = 'http://localhost/Campus_Marketplace';
const DEMO_PASSWORD = 'Password123!';

define('BASE_PATH', dirname(__DIR__));
define('PUBLIC_PATH', BASE_PATH . '/public');

require BASE_PATH . '/app/Core/autoloader.php';
require BASE_PATH . '/app/Core/helpers.php';

use App\Core\Database;

/** Dem so cau lenh MySQL server da thuc thi (toan cuc). */
function questions(): int
{
    $row = Database::fetch("SHOW GLOBAL STATUS LIKE 'Questions'");

    return (int) ($row['Value'] ?? 0);
}

final class Probe
{
    public string $csrf = '';

    public function __construct(private string $jar)
    {
        @unlink($this->jar);
    }

    public function send(string $method, string $url, array $fields = [], array $headers = []): array
    {
        $ch = curl_init($url);
        $respHeaders = [];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$respHeaders): int {
                $name = trim(explode(':', $line, 2)[0]);
                if ($name !== '' && stripos($line, 'HTTP/') !== 0) {
                    $respHeaders[strtolower($name)] = trim(substr($line, strlen($name) + 1));
                }

                return strlen($line);
            },
        ];
        if ($fields !== []) {
            $opts[CURLOPT_POSTFIELDS] = http_build_query($fields);
        }
        if ($headers !== []) {
            $opts[CURLOPT_HTTPHEADER] = $headers;
        }
        curl_setopt_array($ch, $opts);

        $t0 = microtime(true);
        $body = (string) curl_exec($ch);
        $ms = (int) round((microtime(true) - $t0) * 1000);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $size = (int) curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD);
        curl_close($ch);

        preg_match('#name="csrf-token"\s+content="([A-Za-z0-9]+)"#', $body, $m);
        if (($m[1] ?? '') !== '') {
            $this->csrf = $m[1];
        }

        return ['status' => $status, 'ms' => $ms, 'size' => $size, 'body' => $body, 'headers' => $respHeaders];
    }

    public function url(string $path): string
    {
        return BASE_URL . '/' . ltrim($path, '/');
    }

    public function get(string $path): array
    {
        return $this->send('GET', $this->url($path));
    }

    public function post(string $path, array $fields): array
    {
        return $this->send('POST', $this->url($path), $fields);
    }

    public function login(string $email): bool
    {
        $this->get('/login');
        $out = $this->post('/login', ['email' => $email, 'password' => DEMO_PASSWORD, '_token' => $this->csrf]);

        return in_array($out['status'], [200, 302], true);
    }
}

function line(string $label, string $value): void
{
    echo str_pad($label, 46) . $value . PHP_EOL;
}

/** Do mot luot request: status, thoi gian, so query phat sinh. */
function measure(Probe $client, string $path, int $repeat): array
{
    $times = [];
    $deltas = [];
    $status = 0;
    for ($i = 0; $i < $repeat; $i++) {
        $q0 = questions();
        $out = $client->get($path);
        $q1 = questions();
        $status = $out['status'];
        $times[] = $out['ms'];
        $deltas[] = max(0, $q1 - $q0);
    }
    sort($times);
    sort($deltas);
    $mid = (int) floor(count($times) / 2);

    return ['status' => $status, 'ms' => $times[$mid], 'queries' => $deltas[$mid], 'min' => $deltas[0], 'max' => end($deltas)];
}

echo '== CAMPUS MARKETPLACE — do hieu nang ' . date('Y-m-d H:i:s') . " ==\n\n";

$repeat = max(1, (int) ($argv[1] ?? 3));
$probe = new Probe(BASE_PATH . '/storage/tmp/perf_guest.jar');

$firstSeller = Database::fetch("SELECT email FROM users WHERE email LIKE 'e2e.seller.%' ORDER BY user_id DESC LIMIT 1");
$sellerEmail = (string) ($firstSeller['email'] ?? '');
$adminEmail = 'admin@st.vhu.edu.vn';

$seller = new Probe(BASE_PATH . '/storage/tmp/perf_seller.jar');
$admin = new Probe(BASE_PATH . '/storage/tmp/perf_admin.jar');
$okSeller = $sellerEmail !== '' && $seller->login($sellerEmail);
$okAdmin = $admin->login($adminEmail);
line('Tai khoan probe dung de do', $okSeller ? $sellerEmail : '(khong dang nhap duoc seller)');
line('Admin dang nhap', $okAdmin ? 'duoc' : 'KHONG duoc');

$conversationId = (int) (Database::scalar('SELECT conversation_id FROM conversations ORDER BY conversation_id DESC LIMIT 1') ?? 0);
$productId = (int) (Database::scalar('SELECT product_id FROM v_product_listing ORDER BY product_id LIMIT 1') ?? 0);
$sellerUserId = (int) (Database::scalar('SELECT user_id FROM users WHERE email = ?', [$sellerEmail]) ?? 0);

echo "\n-- 1. So query va thoi gian phan hoi (median cua {$repeat} luot) --\n";
line('Trang', 'status | ms | queries (min-max)');

$guestPages = [
    'trang chu' => '/',
    'danh sach san pham' => '/products',
    'danh sach + bo loc' => '/products?parent=1&min=100000&max=900000&sort=favorites',
    'tim tu khoa' => '/products?q=xe',
    'trang 2' => '/products?page=2',
    'chi tiet san pham' => '/products/' . $productId,
    'ho so cong khai' => '/users/' . $sellerUserId,
    'khong tim thay' => '/tu-y-khong-ton-tai',
];
$authPages = [
    'toi dang ban' => '/my/products',
    'yeu thich' => '/my/favorites',
    'giao dich cua toi' => '/my/transactions',
    'thong bao' => '/notifications',
    'danh sach chat' => '/chat',
    'phong chat' => '/chat/' . $conversationId,
    'form dang bai' => '/products/create',
];
$adminPages = [
    'admin dashboard' => '/admin',
    'admin users' => '/admin/users',
    'admin products' => '/admin/products',
    'admin transactions' => '/admin/transactions',
    'admin reports' => '/admin/reports',
    'admin logs' => '/admin/logs',
];

$totals = [];
foreach ([['KHACH', $probe, $guestPages], ['SELLER', $seller, $authPages], ['ADMIN', $admin, $adminPages]] as [$role, $client, $pages]) {
    foreach ($pages as $label => $path) {
        $r = measure($client, $path, $repeat);
        line($role . ' ' . $label, sprintf('HTTP %d | %d ms | %d queries (%d-%d)', $r['status'], $r['ms'], $r['queries'], $r['min'], $r['max']));
        $totals[$role . ' ' . $label] = $r['queries'];
    }
}

echo "\n-- 2. Thu nghiem N+1: cung route, so ket qua khac nhau --\n";
$many = measure($probe, '/products', $repeat);
$none = measure($probe, '/products?q=zzzzkhongcoitem', $repeat);
$one = measure($probe, '/products/' . $productId, $repeat);
$manyCards = (int) (preg_match_all('#class="product-card#u', $probe->get('/products')['body'] ?? '') ?: 0);
line('San pham the hien o /products', (string) $manyCards);
line('/products (nhieu ket qua)', sprintf('%d queries, %d ms', $many['queries'], $many['ms']));
line('/products?q=zzz (0 ket qua)', sprintf('%d queries, %d ms', $none['queries'], $none['ms']));
line('Chenh lech / 12 ket qua', sprintf('%d queries -> %0.2f query per ket qua', $many['queries'] - $none['queries'], ($many['queries'] - $none['queries']) / 12));
line('Ket luan', ($many['queries'] - $none['queries']) <= 14 ? 'KHONG co N+1 theo so dong' : 'CO dang nghi N+1, can xem lai vong lap');

echo "\n-- 2b. Thu nghiem N+1 trong trang phong chat --\n";
$roomBig = Database::fetch('SELECT conversation_id, COUNT(*) AS n FROM messages GROUP BY conversation_id ORDER BY n DESC LIMIT 1');
$roomSmall = Database::fetch('SELECT conversation_id, COUNT(*) AS n FROM messages GROUP BY conversation_id ORDER BY n ASC LIMIT 1');
$ownerOf = static function (int $cid): int {
    $row = Database::fetch('SELECT c.product_id, p.seller_id FROM conversations c JOIN products p ON p.product_id = c.product_id WHERE c.conversation_id = ?', [$cid]);

    return (int) ($row['seller_id'] ?? 0);
};
foreach ([['phong nhieu tin nhat', (int) ($roomBig['conversation_id'] ?? 0), (int) ($roomBig['n'] ?? 0)], ['phong it tin nhat', (int) ($roomSmall['conversation_id'] ?? 0), (int) ($roomSmall['n'] ?? 0)]] as [$label, $cid, $n]) {
    if ($cid <= 0) {
        continue;
    }
    $ownerEmail = (string) (Database::scalar('SELECT email FROM users WHERE user_id = ?', [$ownerOf($cid)]) ?? '');
    $c = new Probe(BASE_PATH . '/storage/tmp/perf_room' . $cid . '.jar');
    if ($ownerEmail !== '' && $c->login($ownerEmail)) {
        $r = measure($c, '/chat/' . $cid, $repeat);
        line($label . ' (' . $n . ' tin)', sprintf('HTTP %d | %d ms | %d queries', $r['status'], $r['ms'], $r['queries']));
    } else {
        line($label, 'khong dang nhap duoc chu phong (user_id ' . $ownerOf($cid) . ')');
    }
}

echo "\n-- 3. EXPLAIN cac cau lenh danh sach / tim kiem (tuong duong sp_search_products) --\n";
$explainSql = [
    'danh sach cong khai (v_product_listing)' => "SELECT product_id, price, thumbnail_url FROM v_product_listing WHERE status = 'SELLING' ORDER BY created_at DESC LIMIT 12",
    'danh sach loc gia + sap xep yeu thich' => 'SELECT product_id FROM v_product_listing WHERE price BETWEEN 100000 AND 900000 ORDER BY favorite_count DESC LIMIT 12',
    'tim kiem tu khoa (giong sp_search_products)' => "SELECT p.product_id, p.title, p.price FROM products p JOIN users u ON u.user_id = p.seller_id JOIN categories c ON c.category_id = p.category_id WHERE p.deleted_at IS NULL AND p.hidden_by_admin = 0 AND p.status = 'SELLING' AND p.expires_at > NOW() AND p.search_text LIKE '%xe%' ORDER BY p.created_at DESC, p.product_id DESC LIMIT 12",
    'loc theo danh muc cha' => "SELECT p.product_id FROM products p WHERE p.deleted_at IS NULL AND p.hidden_by_admin = 0 AND p.status = 'SELLING' AND p.expires_at > NOW() AND (p.category_id = 1 OR p.category_id IN (SELECT c2.category_id FROM categories c2 WHERE c2.parent_id = 1)) ORDER BY p.created_at DESC LIMIT 12",
    'dem so ket qua trang admin' => 'SELECT COUNT(*) FROM products WHERE deleted_at IS NULL',
];
foreach ($explainSql as $label => $sql) {
    $rows = Database::fetchAll('EXPLAIN ' . $sql);
    $parts = [];
    foreach ($rows as $row) {
        $parts[] = sprintf('table=%s type=%s key=%s rows=%s extra=%s', trim((string) ($row['table'] ?? '?')), trim((string) ($row['type'] ?? '')), trim((string) ($row['key'] ?? '')), (string) ($row['rows'] ?? ''), mb_substr(trim(str_replace("\n", ' ', (string) ($row['Extra'] ?? ''))), 0, 52));
    }
    line($label, implode(' ;; ', $parts));

    $t0 = microtime(true);
    Database::fetchAll($sql);
    line('  thoi gian truy van that', sprintf('%d ms', (int) round((microtime(true) - $t0) * 1000)));
}

echo "\n-- 4. Nen anh va Cache-Control --\n";
$rows = Database::fetchAll('SELECT image_url, file_size_bytes, width, height FROM product_images ORDER BY image_id DESC LIMIT 200');
$pairs = [];
foreach ($rows as $r) {
    $rel = (string) $r['image_url'];
    $full = PUBLIC_PATH . '/' . ltrim($rel, '/');
    $thumb = PUBLIC_PATH . '/' . preg_replace('/\.jpg$/i', '_t.jpg', ltrim($rel, '/'));
    if (is_file($full) && is_file($thumb)) {
        $pairs[] = [filesize($full), filesize($thumb), $rel];
    }
}
line('So anh DB co ca goc + thumbnail tren dia', (string) count($pairs) . '/' . count($rows) . ' dong gan nhat');
if ($pairs !== []) {
    $sumBig = array_sum(array_column($pairs, 0));
    $sumSmall = array_sum(array_column($pairs, 1));
    $sample = $pairs[0];
    line('Anh goc ' . basename($sample[2]), sprintf('%.1f KB', $sample[0] / 1024));
    line('Thumbnail ' . basename($sample[2]) . ' (_t.jpg)', sprintf('%.1f KB (%0.1f%% goc)', $sample[1] / 1024, $sample[1] / $sample[0] * 100));
    line('Trung binh 1 cap', sprintf('goc %.1f KB -> thumbnail %.1f KB, giam %0.1f%%', $sumBig / count($pairs) / 1024, $sumSmall / count($pairs) / 1024, (1 - $sumSmall / $sumBig) * 100));
    $dims = getimagesize(PUBLIC_PATH . '/' . ltrim($sample[2], '/'));
    $tdims = getimagesize(PUBLIC_PATH . '/' . preg_replace('/\.jpg$/i', '_t.jpg', ltrim($sample[2], '/')));
    line('Kich thuoc pixel', sprintf('goc %dx%d -> thumbnail %dx%d (edge max 480)', $dims[0], $dims[1], $tdims[0], $tdims[1]));
}
$asset = $probe->send('GET', BASE_URL . '/assets/css/layout.css?v=' . time());
line('Cache-Control css', ($asset['headers']['cache-control'] ?? '(thieu)') . ' | HTTP ' . $asset['status']);
$uploadAsset = $probe->send('GET', BASE_URL . '/' . ltrim($pairs[0][2] ?? 'uploads/', '/'));
line('Cache-Control anh upload', ($uploadAsset['headers']['cache-control'] ?? '(thieu)') . ' | HTTP ' . $uploadAsset['status']);

echo "\n-- 5. Phan trang va LIMIT --\n";
$noLimit = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH . '/app')) as $f) {
    if ($f->isDir() || substr($f->getFilename(), -4) !== '.php') {
        continue;
    }
    $code = (string) file_get_contents($f->getPathname());
    foreach (explode(';', $code) as $stmt) {
        if (preg_match('/\bSELECT\b/iu', $stmt) !== 1) {
            continue;
        }
        $oneLine = trim(preg_replace('/\s+/', ' ', $stmt));
        if (preg_match('/COUNT\(|SUM\(|MAX\(|MIN\(|\bLIMIT\b|WHERE .*(product_id|user_id|conversation_id|transaction_id|category_id|image_id) = \?/iu', $oneLine) === 1) {
            continue;
        }
        if (preg_match('/FROM\s+`?(products|transactions|messages|chat_messages|notifications|reviews|reports|admin_logs|view_history|search_history|users|favorites|follows)\b/iu', $oneLine) === 1) {
            $noLimit[] = str_replace(BASE_PATH . '\\', '', $f->getPathname()) . ': ' . mb_substr($oneLine, 0, 110);
        }
    }
}
line('Cau SELECT chưa thấy LIMIT/aggregate', (string) count($noLimit));
foreach ($noLimit as $hit) {
    echo '    ' . $hit . PHP_EOL;
}

echo "\nTong ket: " . count($totals) . " trang da do, median query cao nhat = " . max($totals) . "\n";
