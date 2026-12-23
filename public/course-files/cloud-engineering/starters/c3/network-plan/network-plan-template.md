# Network plan: Nkwen Traders on AWS (v1)

Author: <your name>   Date (UTC): <YYYY-MM-DD>   Ticket: SNC-MIG-2026-0009

## 1. Summary for Mr. Asong (5 lines, no jargon)

## 2. Address plan
VPC: 10.120.0.0/16, region af-south-1, availability zones af-south-1a and af-south-1b.
| Subnet name | CIDR | AZ | Public or private | What runs here | Usable addresses |
|---|---|---|---|---|---|
| TODO | | | | | |

Check: no subnet overlaps another, and none overlaps 10.20.0.0/16.

## 3. Traffic rules (becomes the security groups in Chapter 5)
| From | To | Port/protocol | Why | Allowed? |
|---|---|---|---|---|
| TODO | | | | |

## 4. DNS records: today and after the move
| Name | Type | Today | After the move | TTL today | TTL one week before |
|---|---|---|---|---|---|
| TODO | | | | | |

## 5. Connection to the offices
(VPN or other; which ranges; what happens if it fails)

## 6. Diagram
(network-plan.png: VPC, subnets in two AZs, load balancer, servers, database, gateways, VPN, offices)

## 7. Costs that run every hour
(name each one and how to keep it small)

## 8. Risks and open questions (at least 4, each with an owner)
