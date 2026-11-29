# MSB evidence pack: documents (FICTIONAL)

Collected by Wouri Shield for the readiness audit, 27-30 Nov 2026. Ticket WS-GRC-2026-0124.

## E-01 Information Security Policy v3 (approved by the board, March 2025)
- Section 4: "Access must be reviewed regularly." Section 6: "Changes follow the Change Management Standard." Section 9: "Personal data is handled according to the law."
- No owner named for data protection. Next review date: March 2026 (passed).

## E-02 Change Management Standard v2.1 (from 1 Sep 2026)
- Normal changes: approved in the tool by an authorised approver who is not the implementer, before implementation.
- Emergency changes: approved in the tool within 48 hours of implementation.

## E-03 Access review records
- One review of CoreBanking roles in January 2026 (Excel, signed by two of eleven managers). No review of CardMS roles since 2024.

## E-04 MFA configuration (screenshots described)
- VPN and webmail: MFA required for all users since 23 Nov 2026 (after the 16 Nov phishing incident).
- Jump server MSB-JUMP01 (the only admin path into the card zone): password only.

## E-05 Card data export
- A scheduled job on MSB-CMS01 emails `card_daily.xlsx` with full card numbers to cards-reports@msb.example every day at 06:00 UTC (since 2023).

## E-06 Data protection
- No register of processing activities. No authorisation request filed with the data protection Authority. Privacy notice on the website from 2022 (does not mention Law No. 2024/017).
- Contracts with the card personalisation bureau and the SMS provider have no data-protection clause.

## E-07 Logging
- Domain controller and core banking logs are sent to the Wouri Shield SIEM and kept 13 months. CardMS and the ATM switch keep their own logs for 90 days only.

## E-08 Interview notes
- Mr. Ekwalla Jean-Paul (IT Director): "Leavers are disabled when HR tells us. HR is slow."
- Ms. Fotso Carine (Compliance Officer & DPO): "I was appointed DPO in July 2026. I have no budget and no register yet."
- Mrs. Bessala Pauline (Head of Cards & Payments): "We need the daily file to answer customer complaints."
