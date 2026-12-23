-- after-delete.sql: customers keep buying after the mistake, before anyone notices.
USE nkt_orders;
DO SLEEP(3);
INSERT INTO orders (id, branch, created_at, total_fcfa, payment, status) VALUES
 (3121, 'ML4', '2026-12-15 14:05:00', 12500, 'mtn_momo', 'paid'),
 (3122, 'CAV', '2026-12-15 14:07:00', 4000, 'cash', 'paid'),
 (3123, 'BAF', '2026-12-15 14:08:00', 23000, 'orange_money', 'paid'),
 (3124, 'NKW', '2026-12-15 14:11:00', 7500, 'mtn_momo', 'paid'),
 (3125, 'ML4', '2026-12-15 14:12:00', 15500, 'bank_transfer', 'pending'),
 (3126, 'CAV', '2026-12-15 14:15:00', 3000, 'cash', 'paid'),
 (3127, 'BAF', '2026-12-15 14:16:00', 9500, 'mtn_momo', 'paid'),
 (3128, 'NKW', '2026-12-15 14:20:00', 41000, 'bank_transfer', 'paid'),
 (3129, 'ML4', '2026-12-15 14:21:00', 6000, 'orange_money', 'paid'),
 (3130, 'CAV', '2026-12-15 14:24:00', 2500, 'cash', 'paid'),
 (3131, 'BAF', '2026-12-15 14:26:00', 18000, 'mtn_momo', 'paid'),
 (3132, 'NKW', '2026-12-15 14:29:00', 5500, 'cash', 'paid'),
 (3133, 'ML4', '2026-12-15 14:31:00', 11000, 'mtn_momo', 'paid'),
 (3134, 'CAV', '2026-12-15 14:33:00', 8500, 'orange_money', 'paid'),
 (3135, 'BAF', '2026-12-15 14:36:00', 27500, 'mtn_momo', 'paid');
