<?php

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Lớp truy cập DB dùng PDO + prepared statement.
 *
 * Quy ước làm việc với database:
 * - Nghiệp vụ đi qua stored procedure sp_* (tự START TRANSACTION/COMMIT), không tự
 *   INSERT/UPDATE các bảng nghiệp vụ, và không bọc sp_* trong transaction của PDO.
 * - Lỗi nghiệp vụ trả về SQLSTATE 45000 với thông báo tiếng Việt -> BusinessException.
 * - Giá DECIMAL được PDO trả về dạng chuỗi, chỉ format khi hiển thị.
 */
final class Database
{
    /** Đánh dấu một vị trí tham số OUT khi gọi procedure. */
    public const OUT = "\0_out\0";

    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host = (string) config('database.host');
        $port = (int) config('database.port', 3306);
        $name = (string) config('database.name');
        $user = (string) config('database.user');
        $pass = (string) config('database.pass');
        $charset = (string) config('database.charset', 'utf8mb4');

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);

        self::$pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        // Múi giờ phiên = +07:00 để NOW() và các trigger/procedure tính đúng thời hạn đăng bài
        self::$pdo->exec("SET time_zone = '" . self::escape((string) config('database.timezone', '+07:00')) . "'");

        return self::$pdo;
    }

    /** Kết nối thành công hay không (dùng cho trang kiểm tra hạ tầng). */
    public static function isConnected(): bool
    {
        try {
            self::pdo();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Thực hiện truy vấn có sẵn placeholder "?".
     *
     * @param array<int|string, mixed> $bindings
     */
    public static function query(string $sql, array $bindings = []): PDOStatement
    {
        try {
            $statement = self::pdo()->prepare($sql);

            self::bind($statement, $bindings);
            $statement->execute();

            return $statement;
        } catch (PDOException $e) {
            self::handleError($e, $sql);
        }
    }

    /** @param array<int|string, mixed> $bindings */
    public static function fetch(string $sql, array $bindings = []): ?array
    {
        $row = self::query($sql, $bindings)->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<int|string, mixed> $bindings @return array<int, array<string, mixed>> */
    public static function fetchAll(string $sql, array $bindings = []): array
    {
        return self::query($sql, $bindings)->fetchAll() ?: [];
    }

    /** @param array<int|string, mixed> $bindings */
    public static function scalar(string $sql, array $bindings = []): mixed
    {
        $row = self::query($sql, $bindings)->fetch(PDO::FETCH_NUM);

        return $row === false ? null : $row[0];
    }

    /** @param array<int|string, mixed> $bindings */
    public static function execute(string $sql, array $bindings = []): int
    {
        return self::query($sql, $bindings)->rowCount();
    }

    public static function lastInsertId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    /**
     * Nhận diện va ràng buộc UNIQUE (SQLSTATE 23000) bên trong DatabaseException.
     *
     * Một số quy tắc "chỉ được làm một lần" nằm trong key của table chứ không phải trigger
     * (uq_review_once, uq_report_open_product...), nên DB báo 1062 chứ không phải 45000. Model
     * bắt lỗi này để đổi thành thông báo tiếng Việt thay vì để người dùng gặp trang 500.
     */
    public static function isUniqueViolation(\Throwable $e): bool
    {
        $previous = $e->getPrevious();

        if ($previous instanceof PDOException) {
            return (string) ($previous->errorInfo[0] ?? '') === '23000';
        }

        return (string) $e->getCode() === '23000';
    }

    /**
     * Gọi procedure không lấy tham số OUT. Luôn closeCursor() để giải phóng kết nối.
     *
     * @param array<int, mixed> $params Dùng Database::OUT cho vị trí tham số OUT không cần lấy.
     */
    public static function call(string $procedure, array $params = []): void
    {
        self::run($procedure, $params, false);
    }

    /**
     * Gọi procedure có tham số OUT: CALL sp(..., @out) -> closeCursor() -> SELECT @out.
     *
     * @param array<int, mixed> $params
     * @return mixed Giá trị OUT (1 tham số) hoặc mảng các giá trị OUT theo thứ tự.
     */
    public static function callWithOut(string $procedure, array $params = []): mixed
    {
        return self::run($procedure, $params, true);
    }

    /** @param array<int, mixed> $params */
    private static function run(string $procedure, array $params, bool $withOut): mixed
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $procedure) !== 1) {
            throw new \InvalidArgumentException('Tên procedure không hợp lệ: ' . $procedure);
        }

        $sql = '';
        $bindings = [];
        $outVariables = [];

        foreach (array_values($params) as $index => $param) {
            if ($index > 0) {
                $sql .= ', ';
            }

            if ($param === self::OUT) {
                $variable = '@out_' . $index;
                $outVariables[] = $variable;
                $sql .= $variable;
                continue;
            }

            $sql .= '?';
            $bindings[] = is_bool($param) ? (int) $param : $param;
        }

        $statement = self::query('CALL `' . $procedure . '` (' . $sql . ')', $bindings);
        $statement->closeCursor();

        if (!$withOut) {
            return null;
        }

        if ($outVariables === []) {
            throw new \InvalidArgumentException('Procedure ' . $procedure . ' không có tham số Database::OUT nào.');
        }

        $row = self::fetch('SELECT ' . implode(', ', $outVariables));
        $values = array_values($row ?? []);

        if (count($values) === 0) {
            return null;
        }

        // Procedure chỉ có 1 tham số OUT (vd sp_toggle_favorite) => trả về giá trị vô hướng.
        return count($values) === 1 ? $values[0] : $values;
    }

    /**
     * Bind theo kiểu dữ liệu thật (ATTR_EMULATE_PREPARES = false).
     *
     * @param array<int|string, mixed> $bindings
     */
    private static function bind(PDOStatement $statement, array $bindings): void
    {
        $position = 1;

        foreach ($bindings as $key => $value) {
            $name = is_int($key) ? $position : ':' . ltrim((string) $key, ':');
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_bool($value) => PDO::PARAM_INT,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR
            };

            $statement->bindValue(is_int($key) ? $position : $name, is_bool($value) ? (int) $value : $value, $type);

            if (is_int($key)) {
                $position++;
            }
        }
    }

    /** Chuyển PDOException thành exception nghiệp vụ hoặc lỗi hệ thống, có ghi log. */
    private static function handleError(PDOException $e, string $sql): void
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $message = trim((string) ($e->errorInfo[2] ?? $e->getMessage()));

        if ($sqlState === '45000') {
            // Lỗi nghiệp vụ do trigger/procedure raisel: hiển thị thông báo tiếng Việt cho người dùng
            Logger::warning('Từ chối theo nghiệp vụ: ' . $message . ' || SQL: ' . self::clip($sql));

            throw new BusinessException($message === '' ? 'Yêu cầu không hợp lệ.' : $message);
        }

        Logger::error('Lỗi database: ' . $message . ' || SQL: ' . self::clip($sql));

        throw new DatabaseException('Hệ thống đang gặp sự cố, vui lòng thử lại sau.', 0, $e);
    }

    private static function escape(string $value): string
    {
        return preg_replace('/[^0-9+\-:]/', '', $value) ?? '';
    }

    private static function clip(string $sql): string
    {
        return mb_substr(preg_replace('/\s+/', ' ', $sql) ?? $sql, 0, 400);
    }

    /** Đóng kết nối (chủ yếu dùng khi chạy CLI/test). */
    public static function reset(): void
    {
        self::$pdo = null;
    }
}
