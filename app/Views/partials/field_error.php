<?php

/**
 * Dòng lỗi hiển thị dưới một trường nhập liệu (chỉ in khi có lỗi).
 *
 * @var string              $field  Tên trường trùng với name của input
 * @var array<string,string> $errors Danh sách lỗi theo trường
 */
$field = (string) ($field ?? '');
$message = (string) (($errors ?? [])[$field] ?? '');

if ($message === '') {
    return;
}
?>
<p class="error-text"><?php echo e($message); ?></p>
