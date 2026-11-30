USE campus_marketplace;
-- =====================================================================
--  08. (TÙY CHỌN) Tác vụ định kỳ bằng MySQL EVENT
--  Cần bật bộ lập lịch:  SET GLOBAL event_scheduler = ON;   (XAMPP: thêm event_scheduler=ON vào my.ini)
--  Nếu không dùng EVENT, hãy gọi 3 thủ tục sp_expire_products / sp_cancel_stale_transactions /
--  sp_purge_expired_tokens từ cron của backend PHP.
-- =====================================================================
CREATE EVENT ev_expire_products
    ON SCHEDULE EVERY 1 HOUR
    DO CALL sp_expire_products(@ev_n1);

CREATE EVENT ev_cancel_stale_transactions
    ON SCHEDULE EVERY 1 HOUR
    DO CALL sp_cancel_stale_transactions(@ev_n2);

CREATE EVENT ev_purge_expired_tokens
    ON SCHEDULE EVERY 1 DAY
    DO CALL sp_purge_expired_tokens(@ev_n3);
