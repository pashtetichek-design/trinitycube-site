# TRINITY static site builder (ASCII-only script; content lives in UTF-8 files)
# Usage (from the repository root): powershell -NoProfile -ExecutionPolicy Bypass -File _src\build.ps1
param([string]$OutDir = (Split-Path $PSScriptRoot -Parent))

$ErrorActionPreference = 'Stop'
$src = $PSScriptRoot
$enc = New-Object Text.UTF8Encoding $false

function Read-Utf8([string]$p) { [IO.File]::ReadAllText($p, [Text.Encoding]::UTF8) }
function Write-Utf8([string]$p, [string]$t) {
  $d = Split-Path $p -Parent
  if (-not (Test-Path $d)) { New-Item -ItemType Directory -Force $d | Out-Null }
  [IO.File]::WriteAllText($p, $t, $enc)
}
function Get-Attr([string]$s) { $s.Replace('&', '&amp;').Replace('"', '&quot;').Replace('<', '&lt;') }

$headHome = "<script>document.documentElement.classList.add('js');try{if(!sessionStorage.getItem('tcIntro')&&!matchMedia('(prefers-reduced-motion: reduce)').matches){document.documentElement.classList.add('intro-on');setTimeout(function(){document.documentElement.classList.remove('intro-on')},4500)}}catch(e){}</script>"
$headPage = "<script>document.documentElement.classList.add('js')</script>"
$preloader = @'
<div class="preloader" id="preloader" aria-hidden="true">
  <svg class="preloader__mark" viewBox="390 252 301 354">
    <polygon points="397,341 540,259 684,341 684,378 540,460 540,424 654,358 609,333 495,399 495,433 465,416 465,381 578,316 540,294 427,358 427,394 397,378"/>
    <polygon points="397,413 540,495 684,413 684,449 540,531 397,449"/>
    <polygon points="397,481 540,563 684,481 684,517 540,599 397,517"/>
  </svg>
</div>
'@

function Get-Ver([string]$f) { $h = (Get-FileHash -Algorithm SHA256 (Join-Path $OutDir $f)).Hash; return $h.Substring(0, 10).ToLower() }
$cssVer = Get-Ver 'assets\css\style.css'
$jsVer = Get-Ver 'assets\js\main.js'

$programs = (Read-Utf8 (Join-Path $src 'programs.json')) | ConvertFrom-Json
$strings = (Read-Utf8 (Join-Path $src 'strings.json')) | ConvertFrom-Json

function Get-Card($p, [string]$lang) {
  $t = $p.$lang
  $more = $strings.$lang.more
  return '<a class="card" href="{{L}}programs/' + $p.slug + '.html" data-reveal><div class="card__img"><img src="{{R}}assets/img/' + $p.image + '" alt="" loading="lazy"><span class="card__tag">' + $t.cat + '</span></div><div class="card__body"><h3 class="card__title">' + $p.name + '</h3><p class="card__text">' + $t.desc + '</p><span class="card__foot link-arrow">' + $more + ' <svg aria-hidden="true"><use href="#i-arrow"/></svg></span></div></a>'
}

# page context: lang, out (relative to lang root), depth inside lang root (0 or 1)
function Get-Context([string]$lang, [string]$out, [int]$depth) {
  $up = '../' * $depth
  if ($lang -eq 'uk') {
    $R = $up; $L = $up
    $alt = $up + 'en/' + $out
    $selfUk = $up + $out; $selfEn = $alt
  } else {
    $R = $up + '../'; $L = $up
    $alt = $up + '../' + $out
    $selfEn = $up + $out; $selfUk = $alt
  }
  @{ R = $R; L = $L; ALT = $alt; SELF_UK = $selfUk; SELF_EN = $selfEn }
}

function Build-Page([string]$lang, [string]$out, [string]$title, [string]$desc, [bool]$isHomePage, [string]$body, [string]$pageId) {
  $depth = ($out.Split('/').Count - 1)
  $c = Get-Context $lang $out $depth
  $layout = Read-Utf8 (Join-Path $src "layout\$lang.html")
  $html = $layout.Replace('{{BODY}}', $body).Replace('assets/css/style.css"', 'assets/css/style.css?v=' + $cssVer + '"').Replace('assets/js/main.js"', 'assets/js/main.js?v=' + $jsVer + '"')
  if ($isHomePage) { $html = $html.Replace('{{HEAD_SCRIPT}}', $headHome).Replace('{{PRELOADER}}', $preloader) }
  else { $html = $html.Replace('{{HEAD_SCRIPT}}', $headPage).Replace("{{PRELOADER}}`r`n", '').Replace("{{PRELOADER}}`n", '').Replace('{{PRELOADER}}', '') }
  $html = $html.Replace('{{TITLE}}', (Get-Attr $title)).Replace('{{DESC}}', (Get-Attr $desc)).Replace('{{PAGE}}', $pageId)
  foreach ($k in 'SELF_UK', 'SELF_EN', 'ALT', 'R', 'L') { $html = $html.Replace('{{' + $k + '}}', $c[$k]) }
  $left = [regex]::Matches($html, '\{\{[A-Z_]+\}\}') | ForEach-Object { $_.Value } | Sort-Object -Unique
  if ($left) { throw "Unresolved placeholders in $lang/$out : $($left -join ', ')" }
  $base = if ($lang -eq 'uk') { $OutDir } else { Join-Path $OutDir 'en' }
  $path = Join-Path $base ($out.Replace('/', '\'))
  Write-Utf8 $path $html
  Write-Host "  $lang/$out"
}

$count = 0
foreach ($lang in 'uk', 'en') {
  Write-Host "[$lang]"
  $allCards = ($programs | ForEach-Object { Get-Card $_ $lang }) -join "`n"

  foreach ($f in Get-ChildItem (Join-Path $src "pages\$lang") -Filter *.html) {
    $raw = Read-Utf8 $f.FullName
    $m = [regex]::Match($raw, '^\s*<!--meta\s+(\{.*?\})\s*-->\s*', 'Singleline')
    if (-not $m.Success) { throw "No meta in $($f.FullName)" }
    $meta = $m.Groups[1].Value | ConvertFrom-Json
    $body = $raw.Substring($m.Length).Replace('{{PROGRAM_CARDS}}', $allCards)
    $isHome = [bool]$meta.home
    Build-Page $lang $meta.out $meta.title $meta.desc $isHome $body ([IO.Path]::GetFileNameWithoutExtension($meta.out))
    $count++
  }

  $tpl = Read-Utf8 (Join-Path $src "templates\program.$lang.html")
  for ($i = 0; $i -lt $programs.Count; $i++) {
    $p = $programs[$i]; $t = $p.$lang
    $others = @()
    for ($j = 1; $j -le 3; $j++) { $others += Get-Card $programs[($i + $j) % $programs.Count] $lang }
    $body = $tpl.Replace('{{OTHER_CARDS}}', ($others -join "`n")).Replace('{{IMAGE}}', $p.image).Replace('{{NAME}}', $p.name).Replace('{{CAT}}', $t.cat).Replace('{{DESC}}', $t.desc).Replace('{{PRICE}}', $t.price).Replace('{{DIRECTION}}', (Get-Attr $p.direction)).Replace('{{CTA}}', $t.cta).Replace('{{GIFT}}', $t.gift)
    $title = $p.name + ' - TRINITY Family Wellness Club'
    Build-Page $lang ('programs/' + $p.slug + '.html') $title $t.desc $false $body 'program'
    $count++
  }
}
Write-Host "Done: $count pages -> $OutDir"
