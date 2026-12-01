# POS print agent

The register is a web page, and a browser can't drive a receipt printer or cash drawer directly. This small
agent runs on the till's computer, listens on `127.0.0.1:9120`, and turns the register's receipt text into
ESC/POS commands (bold lines, paper cut, drawer kick) for the printer.

```
# Node 18+ on the till computer (no packages to install)
PRINTER=192.168.1.50:9100 ORIGINS=http://localhost:5210 node print-agent.mjs     # network printer
PRINTER=/dev/usb/lp0 node print-agent.mjs                                        # USB printer (Linux)
PRINTER=stdout node print-agent.mjs                                              # try it without a printer
```

Then at the register: ⋮ → **Printer** → "Print agent", URL `http://127.0.0.1:9120`, paper 32 (58 mm) or 48
(80 mm) characters, and whether a cash sale opens the drawer. If the agent can't be reached the register falls
back to the browser's print dialog.

- `ORIGINS`: the web addresses of the POS allowed to print (comma-separated), e.g. `http://192.168.1.48:5210`
  when the till opens the POS by the PC's LAN address.
- The cash drawer must be cabled to the printer's drawer port (RJ-11); the agent sends the standard kick (pin 2).
- Run it at start-up (Windows Task Scheduler, a systemd unit, or `pm2`), one per till.
- `node test-agent.mjs` checks the agent against a fake network printer.
