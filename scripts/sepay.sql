-- Additive only. Install before enabling SePay. Amounts are whole VND.
-- A checkout is not an invoice. It reserves neither a voucher nor stock.
CREATE TABLE IF NOT EXISTS sepay_checkouts (
    code CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    order_code VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    customer_id INT UNSIGNED NOT NULL,
    kind VARCHAR(16) NOT NULL,
    amount BIGINT UNSIGNED NOT NULL,
    order_id INT UNSIGNED NULL,
    selection_json TEXT NULL,
    current_code TINYINT UNSIGNED NULL DEFAULT 1,
    created_at BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_sepay_current (order_code,current_code),
    KEY ix_sepay_order (order_id),
    KEY ix_sepay_expiry (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The provider id is the idempotency key, even across multiple webhook deliveries.
-- No raw bank statement, phone number, account balance or signature is logged.
CREATE TABLE IF NOT EXISTS sepay_transfers (
    transaction_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    code CHAR(12) CHARACTER SET ascii COLLATE ascii_bin NULL,
    amount BIGINT UNSIGNED NOT NULL,
    result VARCHAR(32) NOT NULL,
    settled_order_id INT UNSIGNED NULL,
    received_at BIGINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_sepay_settled (settled_order_id),
    KEY ix_sepay_review (result,received_at),
    KEY ix_sepay_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
