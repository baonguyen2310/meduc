-- Add optional public voucher settings and flash-sale targets.
CREATE TABLE IF NOT EXISTS voucher_product_offers (
    campaign_id INT UNSIGNED NOT NULL PRIMARY KEY,
    product_id INT UNSIGNED NULL,
    badge VARCHAR(36) NULL,
    KEY ix_voucher_offer_product (product_id),
    CONSTRAINT fk_voucher_offer_campaign FOREIGN KEY (campaign_id) REFERENCES voucher_campaigns (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
