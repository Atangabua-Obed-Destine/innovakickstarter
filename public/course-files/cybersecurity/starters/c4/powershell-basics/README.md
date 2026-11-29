# PowerShell Basics for Security (Chapter 4)

Three routes. All give full marks. Pick the one your computer allows.

| Route | You need | What you do |
|---|---|---|
| A. Windows laptop | Windows 10 or 11 (PowerShell 5.1 is already installed) | Type the commands in `read-only-commands.ps1` one by one, with a transcript |
| B. PowerShell on Linux | WSL Ubuntu with `pwsh` installed (about 200 MB) | The same commands that exist on Linux (`Get-Process`, `Get-FileHash`, `Get-Help`) |
| C. Browser only | Nothing | `queries.sql` in the lesson's SQL tab (dataset `bhh-reception-pc`) + `Get-FileHash` replaced by `sha256sum` in the IKS terminal or `hashlib` in the Python tab |

Rules:
- **Read-only.** Use `Get-*` commands only. Never `Stop-Process`, `Set-*`, `Remove-*`, or anything copied from the internet that you do not understand.
- Use a normal PowerShell window, not "Run as administrator".
- Before you commit your transcript, remove personal data: your name, Wi-Fi names, public IP addresses.
- Never run a PowerShell command from an email, a chat message or a web page. Attackers use exactly that trick.
