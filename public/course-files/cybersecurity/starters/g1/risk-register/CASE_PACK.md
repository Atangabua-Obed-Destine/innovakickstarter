# Bamenda Hillside Hospital: case pack (FICTIONAL)

Wouri Shield site visit, 23-24 November 2026. Assessor: Mrs. Ngo Bassong Mireille (GRC Lead), with a trainee.
Ticket: WS-GRC-2026-0118. Context: ransomware stopped the EMR on the night of 20-21 November 2026; the Watch Floor helped the hospital recover.
All people, systems and numbers are fictional. Do not add real patient data.

## The hospital
- Private hospital, 120 beds, about 240 staff, Bamenda. Network 10.50.0.0/16 (one flat network), one firewall `bhh-fw01`.
- Systems: EMR `bhh-emr01` (records and lab results), patient portal `portal.bhh.example` (`bhh-portal01`), pharmacy `bhh-pharm01`,
  radiology archive `bhh-pacs01`, file server `BHH-FS01`, backup server `bhh-backup01`, lab results PC `bhh-lab-pc02`,
  infusion pump gateway `bhh-infusion-gw`, CCTV recorder `bhh-nvr01`, about 22 ward and reception PCs. Staff email is a cloud service.
- Budget for security in 2027: about 6 million FCFA (one-off) plus whatever the board agrees later.

## Interview notes
**INT-01 Dr. Achu Florence, Medical Director (23 Nov, 09:00)**
- "Patients first. The night of the ransomware, nurses went back to paper. Two surgeries were delayed."
- "We have no written plan. Divine called me at 03:00 and I decided on the phone."
- Keeps a contact list: police, the ANTIC CIRT, the regional health delegation.
- Has not looked at the new data law. "We keep medical secrecy; is that not enough?"
- Wants a one-page answer for the board meeting on 15 December: what to fix first, and how far from ISO 27001.

**INT-02 Mr. Che Divine, IT Officer (23 Nov, 11:00)**
- Only IT person since 2019. Creates accounts, gives rights, runs backups, checks logs "when there is time".
- One domain admin account, shared with the EMR vendor's engineer. No MFA anywhere.
- Backups: nightly to `bhh-backup01`, then to a disk in the annex on the same network, same admin account. No restore test before the incident.
- Two doctors read the EMR from home through remote desktop with a password only. The lab analyser vendor connects "whenever it wants".
- Pharmacy server runs Windows Server 2016 (support ends January 2027); radiology archive on Ubuntu 20.04.
- No scanning, no change records. "I change things when they break."
- Old PCs were given to a school in 2025 without wiping the disks.

**INT-03 Mr. Tabe Ivo, Administration & HR (23 Nov, 14:00)**
- Staff contracts include medical secrecy and confidentiality. Disciplinary process in the handbook.
- HR does not tell IT when people leave. "Divine finds out." 14 EMR accounts belong to people who left.
- Supplier contracts (EMR, lab analyser, infusion pumps, internet line) have no security clause.

**INT-04 Mrs. Nfor Grace, Matron (24 Nov, 08:30)**
- Wards have paper downtime forms. "They worked, but nobody had practised."
- Power cuts several times a month; the generator starts by hand and takes 10-20 minutes; the server-room UPS lasts about 15 minutes.
- Nurses receive "strange SMS and emails" and ask colleagues what to do. No training has ever been given.
- Two nurse stations have passwords on sticky notes. Ward PCs use shared accounts (`ward1`, `ward2`).

**INT-05 Mr. Fonkwo Elvis, Laboratory Manager (24 Nov, 10:00)**
- Lab results are sent to doctors as WhatsApp photos, or copied to USB drives.
- The analyser vendor uses remote desktop to `bhh-lab-pc02` from the internet.

**INT-06 Mrs. Ndum Rita, Chief Pharmacist (24 Nov, 11:00)**
- The same pharmacist orders and receives stock in the system. Stock gaps "happen".
- A new pharmacy system is planned for 2027. No security requirements yet.

## Documents
- **DOC-01** "IT rules" (one page, 2019): no games, no personal USB drives. Not approved by the board; not shown to new staff.
- **DOC-02** Asset list (from the November 2026 firewall review).
- **DOC-03** Wouri Shield firewall review (November 2026): an allow-all rule in the middle of the rule set, remote desktop from the internet to the lab PC, guest Wi-Fi reaching the file server, old rules.
- **DOC-04** Staff contract template (confidentiality, medical secrecy).
- **DOC-05** Backup steps (in the IT officer's personal notebook).

## Observations (walkthrough)
- **OBS-01 Server room:** key held by the IT officer and the night guard; no entry log; fire extinguisher present; no smoke detector; backup server on the floor near a window; cleaners and vendors enter alone; CCTV covers the corridor.
- **OBS-02 Wards:** PCs logged in all day; patient lists on desks; staff are local administrators; 6 PCs with expired antivirus signatures.
- **OBS-03 Records office and reception:** paper archive locked; scanned records on the file server open to all staff.
