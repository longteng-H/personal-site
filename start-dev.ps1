# 个人网站 - 本地开发服务器启动脚本（后台运行，无窗口）
#   · 网站根目录 = 本脚本所在目录\html —— 自动识别，可整体移动/重命名
#   · PHP 位置自动查找：常见安装路径 -> 系统 PATH
#   · 用法：powershell -ExecutionPolicy Bypass -File start-dev.ps1 [端口]

# ---- 端口 ----
$Port = 8080
if ($args.Count -ge 1 -and $args[0]) { $Port = [int]$args[0] }

# ---- 1. 解析网站根目录（以本脚本位置为准）----
$Base = $PSScriptRoot
if (-not $Base) { $Base = Split-Path -Parent -Path $MyInvocation.MyCommand.Definition }
$Base = $Base.TrimEnd('\')
$DocRoot = Join-Path $Base 'html'

# ---- 2. 自动查找 php.exe ----
$phpExe = $null
$cands = @('F:\php\php.exe')
if ($env:ProgramFiles) { $cands += (Join-Path $env:ProgramFiles 'PHP\php.exe') }
$cands += @('C:\php\php.exe', 'C:\xampp\php\php.exe')
foreach ($c in $cands) {
    if (Test-Path -LiteralPath $c) { $phpExe = $c; break }
}
if (-not $phpExe) {
    $c = Get-Command php -ErrorAction SilentlyContinue
    if ($c) { $phpExe = $c.Source }
}

Write-Host ""
Write-Host " === 个人网站 - 开发服务器 ===" -ForegroundColor Cyan
Write-Host ""
Write-Host "   脚本目录  : $Base"
Write-Host "   网站根目录: $DocRoot"
Write-Host "   PHP       : $phpExe"
Write-Host "   端口      : $Port"
Write-Host ""

# ---- 3. 环境校验 ----
if (-not (Test-Path -LiteralPath (Join-Path $DocRoot 'index.html'))) {
    Write-Host " [X] 找不到网站根目录" -ForegroundColor Red
    Write-Host "     期望路径: $DocRoot"
    Write-Host "     请确认 start-dev.ps1 与 html 文件夹在同一目录下。" -ForegroundColor Yellow
    exit 1
}
if (-not $phpExe) {
    Write-Host " [X] 找不到 php.exe" -ForegroundColor Red
    Write-Host "     请安装 PHP 7.4+ 并加入系统 PATH，或放到 F:\php\php.exe" -ForegroundColor Yellow
    exit 1
}

# ---- 4. 端口占用检查（TCP 探测，比 HTTP 探测更可靠）----
function Test-PortBusy([int]$p) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect('127.0.0.1', $p, $null, $null)
        # 超时 = 无人监听
        if (-not $async.AsyncWaitHandle.WaitOne(800)) { return $false }
        # 连接被拒会在此抛异常 —— 同样视为无人监听
        $client.EndConnect($async)
        return $true
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

if (Test-PortBusy $Port) {
    Write-Host " [!] 端口 $Port 已被占用，服务器可能已经在运行。" -ForegroundColor Yellow
    Write-Host "     直接访问: http://localhost:$Port"
    exit 0
}

# ---- 5. 启动（隐藏窗口，后台常驻）----
try {
    Start-Process -FilePath $phpExe `
        -ArgumentList '-d', 'upload_max_filesize=150M', '-d', 'post_max_size=160M', `
                      '-S', "127.0.0.1:$Port", '-t', $DocRoot `
        -WindowStyle Hidden -ErrorAction Stop
} catch {
    Write-Host " [X] 启动失败: $($_.Exception.Message)" -ForegroundColor Red
    exit 1
}

# ---- 6. 回探确认 ----
Start-Sleep -Milliseconds 900
if (Test-PortBusy $Port) {
    Write-Host " [OK] 服务器已启动！后台运行中" -ForegroundColor Green
    Write-Host "      访问:     http://localhost:$Port" -ForegroundColor Green
    Write-Host "      管理后台: http://localhost:$Port/typecho/admin/" -ForegroundColor Green
    Write-Host ""
    Write-Host " 关闭服务器：taskkill /F /IM php.exe" -ForegroundColor Yellow
} else {
    Write-Host " [!] 已发出启动命令，但端口 $Port 暂时未响应。" -ForegroundColor Yellow
    Write-Host "     稍等 1-2 秒再试，或用 start-dev.bat 查看报错窗口。"
}
