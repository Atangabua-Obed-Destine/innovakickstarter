# Inventory: what still runs in Bamenda (7 January 2027)

| # | What | Where today | Used by | After the weekend |
|---|---|---|---|---|
| 1 | Orders API (`api.nkwen.example`) | nkt-shop01, 10.20.10.11, public 192.0.2.71 | tills, mobile app, branch stock sync | AWS, behind `nkt-prod-alb` |
| 2 | MySQL `nkt_orders`, about 9 GB | nkt-shop01 | the Orders API, analytics office (10.20.20.0/24) | `nkt-prod-mysql` (RDS) |
| 3 | Sync job, every 15 minutes | nkt-shop01 | copies NEW orders to RDS | stopped, then removed |
| 4 | Price-list upload (FTP), Mondays 06:30 WAT | nkt-shop01 | branch PCs | to decide: see constraints |
| 5 | Internal DNS zone `nkwen.example` | nkt-dns01 (10.20.0.53), nkt-dns02 (10.20.0.54) | office PCs and tills | record `api` must change on both servers |
| 6 | Public DNS zone `nkwen.example` | hosted provider, ns1/ns2.bamenda-net.example | everyone outside the offices | record `api` must change |
| 7 | Monitoring | nkt-mon01 (10.20.10.50) | HQ IT | CloudWatch and the Ops Desk dashboard |
| 8 | MoMo payment confirmations | sent to the API by the payment partner | orders paid with `mtn_momo` | must reach the new API |

Already in AWS since 16 November 2026: the shop website, `nkt-prod-alb`, the app servers in two availability zones, `nkt-prod-mysql` (Multi-AZ), the site-to-site VPN to Bamenda.

A certificate in AWS Certificate Manager covers `shop.nkwen.example` and `api.nkwen.example` (issued 12 November 2026).
