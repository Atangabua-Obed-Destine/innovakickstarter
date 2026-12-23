# Constraints and habits (collected by the Ops Desk, 7 January 2027)

Some of these lines matter a lot for the weekend. Some do not. Your squad decides, and says why.

**From Mr. Asong (Nkwen)**
- Ordering may be closed for two hours at most, once, in a night from Saturday to Sunday.
- No change from the 20th of a month to the 5th of the next one: month-end and salary days.
- The branch managers want a printed one-page note before Saturday noon.
- Customer names and phone numbers are in the orders. Our lawyer follows Law No. 2024/017 on personal data for us.

**From Mrs. Ngum (Analytics)**
- The Monday 07:00 WAT sales report reads the Bamenda MySQL directly.
- The team can use a read-only user on the new database, if somebody gives them the name.

**From the branches**
- Mile 4 opens at 07:00 WAT on Sundays. NKW, CAV and BAF open at 08:00 WAT.
- A till can work without the API for about 30 minutes. Then it stops taking orders.
- The new price list is uploaded by FTP on Monday at 06:30 WAT.

**From the servers**
- `nkt-shop01` installs updates at night and restarts by itself at 03:00 UTC when an update needs it.
- `nkt-prod-mysql` has its automatic backup window from 01:00 to 01:30 UTC every day.
- The internal DNS servers copy the zone from nkt-dns01 to nkt-dns02 only when the zone serial number goes up.
- The office printer driver on two HQ PCs is out of date.
- The VPN has two tunnels. Tunnel 2 was tested on 5 January.

**From the Ops Desk**
- Two engineers are on shift until 07:00 WAT on Sunday, then one.
- The hosted DNS provider answers its phone on working days only, 08:00 to 17:00 WAT. Changes in its web console work at any time.
