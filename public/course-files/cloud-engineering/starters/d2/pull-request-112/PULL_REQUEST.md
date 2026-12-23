# Pull request #112: "Reporting database access for finance"

Author: Ms. Ndip Sandrine, MungoCash data team
Change: SNC-CHG-2026-0243
Target: MungoCash production, account 777788889999, af-south-1

## Why
Finance needs the monthly report on 28 December, right after salary day. Today only the data team can read the
reporting database, so finance waits two days for every export.

## What it does
- Finance can connect to the reporting database from home.
- A bucket where finance downloads the monthly export.
- A clearer name for the database resource, and a password variable.

## Testing
- `terraform validate`: Success! The configuration is valid.
- `terraform plan`: looks fine, it only adds things. (plan.txt is attached)

## Reviewers
You (Sanaga Cloud), then Mr. Owona Thierry. Please merge today, finance is waiting.
