# PowerShell Basics for Security (Chapter 4): read-only commands for YOUR OWN Windows laptop.
# Type them one at a time in a normal (not administrator) PowerShell window. Do not run this file as a script.
# Every command here only READS information (Get-*). None of them changes, stops or deletes anything.

# 0. Record everything you type and see into a transcript file (your evidence).
Start-Transcript -Path "$HOME\Documents\ch04-powershell-transcript.txt"

# 1. Which PowerShell is this? Help on any command.
$PSVersionTable.PSVersion
Get-Help Get-Process -Examples

# 2. Processes: the 10 that used the most CPU time, then one program by name.
Get-Process | Sort-Object CPU -Descending | Select-Object -First 10 Name, Id, CPU
Get-Process -Name explorer | Select-Object Name, Id, Path

# 3. Parent and child: Get-CimInstance shows who started each process (like the BHH table).
Get-CimInstance Win32_Process | Select-Object ProcessId, ParentProcessId, Name, CommandLine | Select-Object -First 15

# 4. Services: how many are running, and the ones set to start automatically.
Get-Service | Where-Object Status -eq 'Running' | Measure-Object
Get-Service | Where-Object StartType -eq 'Automatic' | Select-Object Name, Status | Select-Object -First 10

# 5. Accounts on this laptop and who is a local administrator.
Get-LocalUser | Select-Object Name, Enabled, LastLogon
Get-LocalGroupMember -Group Administrators

# 6. Programs that start at logon (the registry Run key): a favourite hiding place for malware.
Get-ItemProperty -Path 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Run'

# 7. A file's SHA-256 hash (go to the folder where you saved triage-notes.txt first).
Get-FileHash -Algorithm SHA256 .\triage-notes.txt

# 8. The last 5 events in the System log (the Security log needs administrator rights).
Get-WinEvent -LogName System -MaxEvents 5 | Select-Object TimeCreated, Id, ProviderName

# 9. Network connections that are open right now.
Get-NetTCPConnection -State Established | Select-Object LocalPort, RemoteAddress, RemotePort, OwningProcess | Select-Object -First 10

# 10. Stop recording. Open the transcript, REMOVE anything personal (names, Wi-Fi names, public IPs), then commit it.
Stop-Transcript
