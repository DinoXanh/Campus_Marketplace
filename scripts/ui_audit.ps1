# Audit giao dien: goc vuong, tuong phan, responsive 375/768/1280, overflow ngang.
# Chay:  powershell -NoProfile -ExecutionPolicy Bypass -File scripts\ui_audit.ps1
# Dieu kien: Chrome (C:\Program Files\Google\Chrome\Application\chrome.exe) + Apache dang phuc vu ung dung.

$ErrorActionPreference = 'Stop'
$base = 'http://localhost/Campus_Marketplace'
$chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe'
$port = 9333
$profile = Join-Path (Get-Location) 'storage\tmp\chrome-profile'
$pages = @('/login', '/register', '/', '/products', '/products/1', '/duong-dan-khong-ton-tai', '/_styleguide')
$widths = @(375, 768, 1280)

if (-not (Test-Path $chrome)) { Write-Output 'Khong tim thay Chrome'; exit 1 }
New-Item -ItemType Directory -Force -Path $profile | Out-Null

$proc = Start-Process -FilePath $chrome -ArgumentList @(
    '--headless=new', "--remote-debugging-port=$port", "--user-data-dir=$profile",
    '--no-first-run', '--disable-gpu', '--disable-extensions', 'about:blank'
) -PassThru -WindowStyle Hidden

function Wait-DevTools {
    for ($i = 0; $i -lt 40; $i++) {
        try {
            $v = Invoke-RestMethod -Uri "http://127.0.0.1:$port/json/version" -TimeoutSec 2
            if ($v.Browser) { return $true }
        } catch { Start-Sleep -Milliseconds 250 }
    }
    return $false
}

if (-not (Wait-DevTools)) { Write-Output 'Khong ket noi duoc DevTools'; $proc.Kill(); exit 1 }

$target = Invoke-RestMethod -Method Put -Uri "http://127.0.0.1:$port/json/new?about:blank" -TimeoutSec 5

$ws = New-Object System.Net.WebSockets.ClientWebSocket
$ct = [System.Threading.CancellationToken]::None
$ws.ConnectAsync([Uri]$target.webSocketDebuggerUrl, $ct).Wait()

$id = 0
function Send-Raw($obj) {
    $json = $obj | ConvertTo-Json -Depth 12 -Compress
    $bytes = [System.Text.Encoding]::UTF8.GetBytes($json)
    $seg = New-Object System.ArraySegment[byte] -ArgumentList @(, $bytes)
    $ws.SendAsync($seg, [System.Net.WebSockets.WebSocketMessageType]::Text, $true, $ct).Wait()
}

function Call-Method($method, $params) {
    $script:id++
    $msg = @{ id = $script:id; method = $method }
    if ($params) { $msg.params = $params }
    Send-Raw $msg
    $buf = New-Object byte[] 400000
    $seg = New-Object System.ArraySegment[byte] -ArgumentList @(, $buf)
    for ($guard = 0; $guard -lt 400; $guard++) {
        $sb = New-Object System.Text.StringBuilder
        do {
            $task = $ws.ReceiveAsync($seg, $ct)
            if (-not $task.Wait(8000)) { throw 'Receive timeout' }
            $res = $task.Result
            [void]$sb.Append([System.Text.Encoding]::UTF8.GetString($buf, 0, $res.Count))
        } while (-not $res.EndOfMessage)
        $obj = $sb.ToString() | ConvertFrom-Json
        if ($obj.id -eq $script:id) { return $obj }
    }
    throw "Khong lay duoc phoi cho $method"
}

$js = @'
(() => {
  const px = (c) => { const m = String(c).match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?/); return m ? [+m[1], +m[2], +m[3], m[4] === undefined ? 1 : +m[4]] : null; };
  const lum = (c) => { const s = [c[0], c[1], c[2]].map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }); return 0.2126 * s[0] + 0.7152 * s[1] + 0.0722 * s[2]; };
  const bgOf = (el) => { let n = el; while (n && n !== document.documentElement) { const c = px(getComputedStyle(n).backgroundColor); if (c && c[3] > 0) return c; n = n.parentElement; } return [255, 255, 255, 1]; };
  const mix = (fg, bg) => { const a = fg[3]; return [fg[0] * a + bg[0] * (1 - a), fg[1] * a + bg[1] * (1 - a), fg[2] * a + bg[2] * (1 - a), 1]; };
  const de = document.documentElement;
  let radiusBad = 0; const radiusSample = [];
  document.querySelectorAll('*').forEach((el) => {
    const cs = getComputedStyle(el);
    const r = [cs.borderTopLeftRadius, cs.borderTopRightRadius, cs.borderBottomLeftRadius, cs.borderBottomRightRadius];
    if (r.some((v) => parseFloat(v) > 0)) { radiusBad++; if (radiusSample.length < 3) radiusSample.push(el.tagName + '.' + String(el.className).slice(0, 22) + ' ' + r.join('/')); }
  });
  let maxRight = 0; const overflowSample = [];
  document.querySelectorAll('body *').forEach((el) => {
    const b = el.getBoundingClientRect();
    if (b.width > 0 && b.right > window.innerWidth + 1) { if (overflowSample.length < 3) overflowSample.push(el.tagName + '.' + String(el.className).slice(0, 22) + ' right=' + Math.round(b.right)); if (b.right > maxRight) maxRight = Math.round(b.right); }
  });
  let checked = 0, low = 0; const lowSample = []; let minRatio = 99;
  document.querySelectorAll('body *').forEach((el) => {
    const t = Array.from(el.childNodes).filter((n) => n.nodeType === 3).map((n) => n.textContent.trim()).join(' ');
    if (!t) return;
    const b = el.getBoundingClientRect(); if (!b.width || !b.height) return;
    const cs = getComputedStyle(el); if (+cs.opacity < 0.5) return;
    const bg = bgOf(el); const fg = mix(px(cs.color) || [0, 0, 0, 1], bg);
    const L1 = lum(fg), L2 = lum(bg);
    const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
    const size = parseFloat(cs.fontSize), weight = +cs.fontWeight;
    const need = (size >= 24 || (size >= 18.66 && weight >= 700)) ? 3 : 4.5;
    checked++; if (ratio < minRatio) minRatio = +ratio.toFixed(2);
    if (ratio < need) { low++; if (lowSample.length < 3) lowSample.push({ text: t.slice(0, 22), ratio: +ratio.toFixed(2), need, fg: cs.color }); }
  });
  const fields = Array.from(document.querySelectorAll('input:not([type=hidden]), select, textarea'));
  const noLabel = fields.filter((el) => !(el.getAttribute('aria-label') || el.closest('label') || (el.id && document.querySelector('label[for="' + el.id + '"]')))).map((el) => el.tagName + '#' + (el.id || el.name));
  const imgs = Array.from(document.querySelectorAll('img'));
  return JSON.stringify({
    vw: window.innerWidth, scrollW: de.scrollWidth, clientW: de.clientWidth,
    overflowX: de.scrollWidth - de.clientWidth, maxRight, overflowSample,
    radiusBad, radiusSample, textChecked: checked, contrastFail: low, contrastMin: minRatio === 99 ? null : minRatio, lowSample,
    fields: fields.length, noLabel, imgs: imgs.length, noAlt: imgs.filter((i) => !i.hasAttribute('alt')).length,
    viewportMeta: !!document.querySelector('meta[name=viewport]'), lang: de.lang
  });
})()
'@

Write-Output 'page,width,vw,scrollW,overflowX,radiusBad,contrastFail,contrastMin,fields,noLabel,noAlt'
foreach ($p in $pages) {
    Call-Method 'Page.enable' $null | Out-Null
    Call-Method 'Page.navigate' @{ url = ($base + $p) } | Out-Null
    Start-Sleep -Milliseconds 1800
    foreach ($w in $widths) {
        Call-Method 'Emulation.setDeviceMetricsOverride' @{ width = $w; height = 850; deviceScaleFactor = 1; mobile = ($w -lt 768) } | Out-Null
        Start-Sleep -Milliseconds 700
        $r = Call-Method 'Runtime.evaluate' @{ expression = $js; returnByValue = $true; awaitPromise = $false }
        $m = ($r.result.result.value | ConvertFrom-Json)
        Write-Output ('{0},{1},{2},{3},{4},{5},{6},{7},{8},{9},{10}' -f $p, $w, $m.vw, $m.scrollW, $m.overflowX, $m.radiusBad, $m.contrastFail, $m.contrastMin, $m.fields, ($m.noLabel -join '|'), $m.noAlt)
        if ($m.overflowSample.Count -gt 0) { Write-Output ('    overflow: ' + ($m.overflowSample -join ' ; ')) }
        if ($m.radiusSample.Count -gt 0) { Write-Output ('    radius: ' + ($m.radiusSample -join ' ; ')) }
        if ($m.lowSample.Count -gt 0) { Write-Output ('    contrast: ' + (($m.lowSample | ForEach-Object { $_.text + ' ' + $_.ratio + ' (can ' + $_.need + ')' }) -join ' ; ')) }
    }
}

$ws.Dispose()
try { $proc.Kill() } catch { }
Write-Output 'XONG'
