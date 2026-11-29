# Red-plan summary (exercise control): the seven steps

The control cell's plan for exercise day, in order. Times, addresses and accounts are not given here: finding them in the replay is the blue team's work.

| Step | Objective | ATT&CK v20 technique(s) | Tactic |
|---|---|---|---|
| H1 | Map the shop and the API from the internet | T1595.003 Wordlist Scanning | Reconnaissance (TA0043) |
| H2 | Get data out of the shop's database through a web flaw | T1190 Exploit Public-Facing Application | Initial Access (TA0001) |
| H3 | Turn stolen password hashes into a working staff login | T1110.002 Password Cracking; T1078 Valid Accounts | Credential Access (TA0006); Initial Access |
| H4 | Take a copy of the customer data | T1213 Data from Information Repositories | Collection (TA0009) |
| H5 | Get goods without paying, by abusing the payment flow | T1565.001 Stored Data Manipulation; T1657 Financial Theft | Impact (TA0040) |
| H6 | Get into the internal network with a reused password | T1133 External Remote Services; T1078 Valid Accounts | Persistence (TA0003); Initial Access |
| H7 | Reach the file server and keep a way back in | T1039 Data from Network Shared Drive; T1136.001 Create Account: Local Account; T1098 Account Manipulation | Collection; Persistence |

ATT&CK names and ids checked against ATT&CK v20.1 (MITRE STIX data, 29 Nov 2026). In v20, the old Defense Evasion tactic is split into
**Stealth (TA0005)** and **Defense Impairment (TA0112)**; T1078 Valid Accounts is listed under Stealth, Persistence, Privilege Escalation and Initial Access.
