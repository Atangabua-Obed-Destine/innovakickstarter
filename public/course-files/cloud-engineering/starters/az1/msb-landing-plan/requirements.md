# MSB requirements for the Azure landing plan (agreed 14 December 2026)

Client: Mbengwi Savings Bank Plc, HQ Akwa (Douala), 22 agencies. Contacts: Mr. Ekwalla Jean-Paul (IT Director),
Ms. Fotso Carine (Compliance Officer and DPO). Ticket: SNC-OPS-2026-0637.

## Today
- Everything runs in the Douala data centre (Akwa). On-premises network 10.30.0.0/16. Active Directory corp.msb.example.
- Microsoft 365 for email and Teams (msb.example), Entra ID tenant 00000000-0000-0000-0000-0000000000aa.
- A pilot subscription MSB-DR-PILOT (00000000-0000-0000-0000-0000000000bb) in South Africa North, VNet 10.31.0.0/16,
  built quickly in November. Its review (the Azure minor lessons) found: an external consultant with Owner and Global Administrator
  rights and no MFA, RDP open to the internet, a public blob container in West Europe, a failing SQL backup, and a
  budget of US$500 a month already exceeded.

## Systems and recovery targets (from the disaster recovery plan, Chapter 9)
| System | Business RPO | Business RTO |
|---|---|---|
| Core banking database (SQL Server) | 15 minutes | 4 hours |
| Agency teller application (IIS) | 15 minutes (data in core banking) | 4 hours |
| Mobile banking API | 15 minutes | 8 hours |
| Active Directory (2 domain controllers) | 24 hours | 2 hours |
| File shares | 24 hours | 24 hours |
| Email and Teams (Microsoft 365) | MSB protects its own data | 4 hours |

## What MSB wants in Azure (phase 1)
1. A disaster recovery site for the systems above, "pilot light" style: a domain controller and the SQL Server running,
   the application servers created but stopped (deallocated) until a disaster.
2. A landing zone that can later host new workloads: clear subscriptions, naming, tags, policies and budgets.
3. Identity: staff keep one account (synced from AD). Admins use separate admin accounts with MFA. Two cloud-only
   emergency access (break-glass) accounts exist and must stay.
4. Network: private connection to Akwa (site-to-site VPN now, ExpressRoute maybe later). No server reachable from the internet.
5. Backup and monitoring with alerts to the MSB IT on-call group.
6. Budget: the board approved up to US$2,500 a month for phase 1 (DR site, all costs).

## Region choice
MSB measured the round-trip time from the Akwa office on 10 December 2026 (teaching data):
South Africa North about 78 ms, France Central about 112 ms.
Ms. Fotso Carine reminds us: customer data in Azure is personal data. Cameroon's Law No. 2024/017 of 23 December 2024
requires prior authorisation from the Personal Data Protection Authority to transfer personal data abroad; the
implementing decree was not adopted as of March 2026. Both regions are abroad. This is not legal advice.

## Pilot-light bill of materials (for the estimate)
| Item | Quantity |
|---|---|
| VM Standard_B2ms Windows (730 h) | 1 |
| VM Standard_E4s_v5 Windows (730 h) | 1 |
| Premium SSD P10 (128 GiB) | 3 |
| Premium SSD P20 (512 GiB) | 1 |
| VPN Gateway VpnGw1AZ | 1 |
| Azure Bastion Basic | 1 |
| Azure Backup protected instance (up to 500 GB) | 3 |
| Azure Backup storage, geo-redundant (GRS) | 600 |
| Log Analytics data ingestion | 20 |

The teller application VM (D4s_v5) and the mobile API VM stay deallocated: you pay only for their disks (counted in the P10 disks above).
