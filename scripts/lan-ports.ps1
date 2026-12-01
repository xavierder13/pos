# Expose the POS dev stack to other devices on the LAN (Windows host,
# WSL 2 in NAT mode). Run as Administrator, and again after a reboot or a
# `wsl --shutdown` (WSL's IP changes). Re-running is safe: rules are replaced.
#
#   5210  React dev (Vite)    8210  API (nginx)
#   8211  phpMyAdmin          8212  Mailpit
#   8213  Marketing site (website/)
#
# Devices reach them at http://<this PC's LAN IP>:<port>.

$ErrorActionPreference = 'Stop'

$wslIp = ((wsl.exe hostname -I) -split '\s+' | Where-Object { $_ -match '^\d+\.\d+\.\d+\.\d+$' } | Select-Object -First 1)
if (-not $wslIp) { throw 'Could not read the WSL IP (is WSL running?).' }
Write-Host "WSL IP: $wslIp"

foreach ($port in 5210, 8210, 8211, 8212, 8213) {
    netsh interface portproxy delete v4tov4 listenaddress=0.0.0.0 listenport=$port 2>$null | Out-Null
    netsh interface portproxy add v4tov4 listenaddress=0.0.0.0 listenport=$port connectaddress=$wslIp connectport=$port | Out-Null

    $name = "WSL POS $port"
    Get-NetFirewallRule -DisplayName $name -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    New-NetFirewallRule -DisplayName $name -Direction Inbound -Action Allow -Protocol TCP -LocalPort $port -RemoteAddress LocalSubnet -Profile Any | Out-Null
}

netsh interface portproxy show v4tov4
