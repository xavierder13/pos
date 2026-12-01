# Rebuilding the printable user guide

`../POS-User-Guide.docx` is generated: change the text in `build.js` (and the Markdown guides beside it),
not the .docx. The host has no Node, so both steps run in Docker, from the project root:

```bash
bash docs/user-guide/tools/shots.sh          # fresh screenshots → tools/shots/ (makes one real sale)
docker run --rm -v "$PWD/docs/user-guide:/g" -w /g/tools ghcr.io/puppeteer/puppeteer:latest \
  sh -c 'npm install --silent --no-audit --no-fund docx >/dev/null 2>&1; node build.js'
```

Check the result in Word / WPS, or render it to PDF with LibreOffice.
