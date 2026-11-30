<?php

/**
 * Modal vuông xác nhận các hành động không thể hoàn tác (xóa bài, xóa ảnh).
 *
 * Form gốc vẫn POST bình thường khi trình duyệt tắt JS; JS chỉ chặn submit để hỏi lại một lần.
 */
?>
<div class="modal-backdrop" id="confirm-modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="confirm-modal-title">
        <div class="modal-header">
            <h3 class="modal-title" id="confirm-modal-title">Xác nhận</h3>
            <button type="button" class="toast-close" data-modal-close aria-label="Đóng">&times;</button>
        </div>
        <div class="modal-body">
            <p data-confirm-body></p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-modal-close>Hủy</button>
            <button type="button" class="btn btn-danger" data-confirm-submit>Xóa</button>
        </div>
    </div>
</div>
