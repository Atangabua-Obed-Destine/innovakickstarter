-- Nkwen Orders API (training copy): database schema and 12 sample orders.
-- The MySQL image runs this file ONCE, the first time the data folder is empty.
-- FICTIONAL data. Times are UTC.

CREATE TABLE IF NOT EXISTS orders (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  branch         CHAR(3)      NOT NULL,
  payment_method VARCHAR(20)  NOT NULL,
  items_json     TEXT         NOT NULL,
  delivery       BOOLEAN      NOT NULL DEFAULT FALSE,
  total_fcfa     INT          NOT NULL,
  created_at     DATETIME     NOT NULL
);

INSERT INTO orders (branch, payment_method, items_json, delivery, total_fcfa, created_at) VALUES
  ('NKW', 'cash', '[{"sku":"TOMATO-PASTE-70G","qty":5,"unit_price_fcfa":150},{"sku":"MILK-POWDER-400G","qty":4,"unit_price_fcfa":2900},{"sku":"SARDINES-125G","qty":6,"unit_price_fcfa":600}]', TRUE, 17450, '2026-12-01 08:00:00'),
  ('ML4', 'orange_money', '[{"sku":"SARDINES-125G","qty":4,"unit_price_fcfa":600}]', TRUE, 3900, '2026-12-01 13:17:00'),
  ('CAV', 'cash', '[{"sku":"FLOUR-50KG","qty":5,"unit_price_fcfa":21000},{"sku":"RICE-25KG","qty":6,"unit_price_fcfa":18500}]', TRUE, 217500, '2026-12-01 08:34:00'),
  ('BAF', 'bank_transfer', '[{"sku":"SARDINES-125G","qty":2,"unit_price_fcfa":600},{"sku":"SOAP-BAR","qty":5,"unit_price_fcfa":400}]', FALSE, 3200, '2026-12-02 13:51:00'),
  ('NKW', 'orange_money', '[{"sku":"MILK-POWDER-400G","qty":1,"unit_price_fcfa":2900},{"sku":"SOAP-BAR","qty":4,"unit_price_fcfa":400},{"sku":"FLOUR-50KG","qty":5,"unit_price_fcfa":21000}]', FALSE, 109500, '2026-12-02 08:08:00'),
  ('ML4', 'cash', '[{"sku":"SARDINES-125G","qty":4,"unit_price_fcfa":600},{"sku":"FLOUR-50KG","qty":5,"unit_price_fcfa":21000}]', FALSE, 107400, '2026-12-02 13:25:00'),
  ('CAV', 'mtn_momo', '[{"sku":"SARDINES-125G","qty":6,"unit_price_fcfa":600}]', FALSE, 3600, '2026-12-03 08:42:00'),
  ('BAF', 'orange_money', '[{"sku":"MILK-POWDER-400G","qty":5,"unit_price_fcfa":2900},{"sku":"RICE-25KG","qty":3,"unit_price_fcfa":18500},{"sku":"SUGAR-1KG","qty":4,"unit_price_fcfa":850}]', FALSE, 73400, '2026-12-03 13:59:00'),
  ('BAF', 'cash', '[{"sku":"MILK-POWDER-400G","qty":2,"unit_price_fcfa":2900},{"sku":"OIL-5L","qty":3,"unit_price_fcfa":6200}]', FALSE, 24400, '2026-12-03 08:16:00'),
  ('ML4', 'mtn_momo', '[{"sku":"FLOUR-50KG","qty":6,"unit_price_fcfa":21000},{"sku":"SOAP-BAR","qty":1,"unit_price_fcfa":400},{"sku":"TOMATO-PASTE-70G","qty":5,"unit_price_fcfa":150}]', FALSE, 127150, '2026-12-04 13:33:00'),
  ('NKW', 'cash', '[{"sku":"MILK-POWDER-400G","qty":5,"unit_price_fcfa":2900},{"sku":"RICE-25KG","qty":2,"unit_price_fcfa":18500}]', FALSE, 51500, '2026-12-04 08:50:00'),
  ('CAV', 'cash', '[{"sku":"TOMATO-PASTE-70G","qty":2,"unit_price_fcfa":150},{"sku":"OIL-5L","qty":3,"unit_price_fcfa":6200}]', TRUE, 20400, '2026-12-04 13:07:00');
