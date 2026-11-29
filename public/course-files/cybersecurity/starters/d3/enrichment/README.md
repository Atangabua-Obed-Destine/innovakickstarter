# Automating Enrichment (Chapter 9: SOC Operations & Automation)

Ticket WS-SOC-2026-5701 (GHEF, a reported phishing email) came with 20 lines of indicators.
Looking each one up by hand takes about 15 minutes. Your script will do it in one second, the same way every time.

## Files

| File | What it is |
|---|---|
| `indicators.txt` | The indicators copied from the ticket. Some are defanged (`[.]`, `hxxp`), some repeat, one line is not an indicator. |
| `intel.json` | Wouri Shield's offline intel cache: score 0-100, sources, TLP label. |
| `enrich.py` | Your script. Every function with `TODO` is yours to write. `main()` is already written. |
| `test_enrich.py` | Self-check tests. They use their own small made-up data. |

All data is **fictional**: documentation IP ranges, `.test` domains and made-up SHA-256 hashes that match no real file.

## Rules your code must follow

- **Internal** means the three RFC 1918 ranges only (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`). Internal IPs are not looked up.
- **Verdict** from the score: 70 or more = malicious, 40 to 69 = suspicious, below 40 = clean, not in the cache = unknown.
- **TLP:RED** indicators were shared with us by a partner on condition that we do not pass them on. They appear as `[TLP:RED withheld]` in anything shared with the client (`enriched.csv`).
- Standard library only. No internet access is needed.

## Steps

1. Copy this folder to `innova-cybersecurity/ch09-soc-operations/enrichment/`.
2. Run `python -m unittest -v`. Every test fails with `NotImplementedError: TODO ...`. That is expected.
3. Write the functions in this order: `refang`, `classify`, `is_internal`, `verdict_for`, `load_intel`, `enrich`, `share_value`, `summarise`, `read_indicators`. Run the tests after each one.
4. When all tests pass, run `python enrich.py`. Read the table and `enriched.csv`.
5. Check two results by hand against `intel.json`.

## Never

- Never put an API key in the code. A real intel service reads it from an environment variable.
- Never send client data or TLP:RED indicators to a public website or public AI tool.
