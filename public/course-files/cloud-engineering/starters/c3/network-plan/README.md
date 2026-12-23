# Nkwen Traders: network plan for the move to AWS (Chapter 3 project)

Ticket SNC-MIG-2026-0009, requested by Mrs. Ebai Clarisse. Client: Nkwen Traders Ltd. (FICTIONAL).

Your job: write the network plan Mr. Asong Bertrand (Head of Engineering) will approve before the move.

Files in this folder:
- `nkwen-systems-and-traffic.md`: what runs today and who talks to whom (your input).
- `network-plan-template.md`: the plan to fill in. Keep the headings.

Rules:
- AWS VPC range is fixed: 10.120.0.0/16 in af-south-1 (Cape Town). Offices keep 10.20.0.0/16.
- Use two availability zones for everything that must stay up.
- Every rule names a source. "Anywhere" only for the public website ports.
- Use only names and addresses from these files. No real company data, no real account ids, no keys.
- Draw the diagram with the free diagram tool linked in the lesson and export a PNG next to the plan.
