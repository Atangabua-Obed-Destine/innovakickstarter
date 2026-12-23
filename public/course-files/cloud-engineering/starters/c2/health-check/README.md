# Server health check for the Ops Desk

`health_check.py` answers one question fast: **is this server healthy, and if not, what is wrong?**
It checks four things and prints one line for each, then an OVERALL line:

| Check | OK | WARNING | CRITICAL |
|---|---|---|---|
| Disk use (every file system) | below 80% | 80% or more | 90% or more |
| Services: nginx, php8.3-fpm, mysql, ssh, cron | active | - | anything else |
| Failed SSH logins in the last 24 hours | below 20 | 20 or more | 100 or more |
| Days left on the web certificate | 30 or more | below 30 | below 7 |

The exit code follows the monitoring-plugin habit: **0 = OK, 1 = WARNING, 2 = CRITICAL**.
The script only reads. It never restarts, deletes or changes anything.

## Files
| File | What it is |
|---|---|
| `health_check.py` | The script. Finish TODO 1 to TODO 5. |
| `test_health_check.py` | Self-check tests with small made-up inputs. |
| `samples/` | What nkt-shop01 showed at 04:40 UTC on Monday 23 November 2026 (ticket SNC-OPS-2026-0602). |

`samples/` holds `df_h.txt` (`df -h`), `services.txt` (one `name state` line per service),
`auth.log` (the SSH log), `cert.txt` (`openssl x509 -noout -enddate`) and `now.txt`
(the time of the check, so the results do not change with today's date).

## Run it
```bash
python3 -m unittest -v                        # fails at first: that is expected
python3 health_check.py --samples samples     # the Monday morning check
echo $?                                        # the exit code
python3 health_check.py --live                # on your own Linux or WSL machine
```
On your own machine some services will not exist: they show as CRITICAL. That is fine.
Change the `SERVICES` list to the ones you run.

## Runbook (fill this in for your project)
- **When to use it:** (the alarm or the phone call that makes you run it)
- **What you need:** (access, Python 3, sudo for the auth log)
- **Steps, each with the expected result:**
- **How to roll back:** (it changes nothing: say so, and say what to do if it hangs)
- **Escalate to:**
- **Last tested:** (date and machine)
