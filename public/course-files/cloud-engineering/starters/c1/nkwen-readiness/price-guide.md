# Sanaga Cloud price guide for first conversations (TEACHING ESTIMATES)

These are rough, rounded-up monthly figures that Sanaga uses in first
conversations. They are NOT quotes from AWS. Real prices change, and they
depend on the region, the size and how much is used. Before any decision,
Sanaga checks the AWS Pricing Calculator (calculator.aws) with the client.
Teaching rate: 1 US$ = 600 FCFA.

| What | Example size | Estimate per month |
|---|---|---|
| Shop and Orders API on one cloud server (Amazon EC2), Cape Town region | 2 vCPU, 4 GB RAM | US$45 (27,000 FCFA) |
| Managed MySQL database (Amazon RDS), small, with daily backups | 2 vCPU, 2 GB RAM, 50 GB | US$60 (36,000 FCFA) |
| Backup copies in object storage (Amazon S3) | 300 GB | US$8 (4,800 FCFA) |
| Data sent out to customers and tills | about 100 GB | US$12 (7,200 FCFA) |
| Cloud file sharing instead of nkt-files01 (for example SharePoint, already in many Microsoft 365 plans) | 12 users | check the current plan first |
| Monitoring, alerts and a monthly cost review by Sanaga | - | 150,000 FCFA |
| Night and weekend Ops Desk cover by Sanaga (optional) | - | 120,000 FCFA |

Things that often surprise clients:
- Some services cost money every hour they exist, even when nobody uses them
  (for example a NAT gateway or a load balancer).
- Prices are in US$. When the FCFA price of a dollar moves, the bill moves.
- Data sent out of the cloud is charged; data sent in is usually free.
- A move costs work once (planning, testing, the move itself). That is separate
  from the monthly cost.
