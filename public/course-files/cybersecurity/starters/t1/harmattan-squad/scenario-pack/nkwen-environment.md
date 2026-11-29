# Nkwen Traders: practice environment (exercise copy)

| Host | Address | Role |
|---|---|---|
| nkt-fw01 | 10.20.10.1 (public 192.0.2.65) | Firewall and staff SSL VPN (local accounts on the firewall, no MFA; VPN pool 10.20.250.0/24) |
| nkt-web01 | 10.20.10.11 (public 192.0.2.70) | Online shop `shop.nkwen.example` (Laravel, PHP 8.3), with an admin panel at `/admin` |
| nkt-api01 | 10.20.10.12 (public 192.0.2.71) | Orders API `api.nkwen.example`, including the payment callback endpoint |
| nkt-db01 | 10.20.10.20 | MySQL: customers, orders, stock |
| NKT-FILES01 | 10.20.10.25 | Windows Server 2019 file server: shares `prices`, `finance`, `hr` (local accounts, no domain) |
| nkt-backup01 | 10.20.10.40 | Nightly backups |
| NKT-HQ-PC01..04 | 10.20.10.101-104 | Office PCs at HQ Bamenda |
| Watch Floor health check | 10.20.10.60 | Calls `/health` every 5 minutes |

## How a customer pays
1. The customer places an order on the shop (`POST /checkout`) and is sent to the payment page.
2. The customer pays by MTN MoMo or Orange Money through the **MungoCash Pay** merchant gateway (`pay.mungocash.example`, merchant NKT-SHOP-0042).
3. The gateway calls the Orders API back to say the payment succeeded. The callback names the gateway's transaction reference, the order and the amount.
   The gateway calls back from **198.51.100.72**.
4. The shop marks the order **paid**, and the branch releases the goods at pickup.
5. Each morning the gateway sends a **settlement report** of every payment it really received.

## Known weaknesses before the exercise (from earlier work)
- November scan: critical PHP findings on the internet-facing servers (Chapter 5 report).
- The admin panel uses one shared account for the e-commerce team, with no MFA.
- Some staff use the same password for the shop admin panel, the VPN and the file server.
