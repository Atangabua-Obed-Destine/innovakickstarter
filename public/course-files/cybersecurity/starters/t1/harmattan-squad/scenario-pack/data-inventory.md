# Nkwen Traders: data inventory (extract, 30 Nov 2026)

| Data set | Where | Records | Fields | Personal data? | Card data? |
|---|---|---|---|---|---|
| Customers | nkt-db01 `customers`; exportable from the admin panel (Customers > Export CSV) | 18,452 | customer id, full name, phone number, email, town, delivery address, total spent | Yes | No |
| Orders | nkt-db01 `orders` | about 61,000 | order id, customer id, items, amount, payment method, gateway reference, status | Yes (linked to customers) | No |
| Payments | the gateway, not Nkwen | n/a | Nkwen stores only the gateway reference and a masked wallet number | Masked only | No |
| Staff payroll | NKT-FILES01 share `finance` | 64 staff | name, salary, bank account number, phone | Yes | No |
| Supplier invoices | NKT-FILES01 share `finance` | about 2,300 files | company details, amounts | Mostly business data | No |
| Price lists | NKT-FILES01 share `prices` | 40 files | products and prices | No | No |

Nkwen Traders accepts **cash, MTN MoMo, Orange Money and bank transfer**. It does **not** accept payment cards online or in branches,
and it stores, processes and transmits no card numbers.

Data protection contact: Mrs. Ngum Esther (Head of Analytics) acts as data protection contact until a data protection officer is appointed.
