# Nkwen Traders: systems and traffic today (from Mr. Asong's notes and the port inventory, 5 November 2026)

The move has two steps. Phase 1: the shop website (and its database copy) moves to AWS on Monday 16 November 2026.
Phase 2, early next year: the Orders API, the tills, the branch stock sync and the MySQL database of record.
This plan must be approved before phase 1 and cover both phases.

## Places
- HQ Bamenda: server room with nkt-shop01 (10.20.10.11), nkt-dns01/02 (10.20.0.53/.54), nkt-mon01 (10.20.10.50).
- Analytics office (Mrs. Ngum Esther): 10.20.20.0/24, Power BI reports read MySQL.
- Branches: NKW Nkwen, ML4 Mile 4, CAV Commercial Avenue, BAF Bafoussam (10.20.4.0/24). LMB Limbe opens in 2027.
- Each branch: router, 3 tills, 2-4 office PCs, printers. Branches reach HQ through a WAN/VPN today.

## Systems on nkt-shop01 today
| System | Port | Used by |
|---|---|---|
| Shop website (nginx + PHP) | 80, 443 | customers on the internet |
| Orders API (Laravel) | 443 | tills, mobile app, branch stock sync |
| MySQL | 3306 | the shop and API; analytics office |
| Redis cache | 6379 (local) | the shop only |
| FTP price-list upload (vsftpd) | 21 | branch PCs, every Monday |
| node_exporter metrics | 9100 | nkt-mon01 monitoring |
| SSH admin | 22 | HQ IT, Sanaga Ops Desk |

## Public DNS today (hosted by a local provider)
shop / api: A 192.0.2.71, TTL 86400. www, promo: CNAME shop, TTL 3600. MX mail.nkwen.example.

## Wishes and limits
- Month-end and salary week are the busiest days; the shop must stay up if one data centre fails.
- Budget-minded: explain any component that costs money every hour (NAT gateway, VPN, load balancer).
- Customer data is personal data under Cameroon's Law No. 2024/017.
