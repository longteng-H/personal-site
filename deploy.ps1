# =====================================================================
# 个人网站 - Windows 一键部署 / 本地预览
#
#   powershell -ExecutionPolicy Bypass -File deploy.ps1
#   powershell -ExecutionPolicy Bypass -File deploy.ps1 local
#   powershell -ExecutionPolicy Bypass -File deploy.ps1 deploy
#   powershell -ExecutionPolicy Bypass -File deploy.ps1 deploy -WithData
#
# 第一次运行会引导填写服务器信息，存到 deploy.conf，以后不用再填。
# =====================================================================

param(
    [ValidateSet('', 'local', 'deploy', 'config')]
    [string]$Action = '',
    [int]$Port = 8080,
    [switch]$WithData,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'
$Base = $PSScriptRoot
if (-not $Base) { $Base = Split-Path -Parent $MyInvocation.MyCommand.Definition }
$ConfPath = Join-Path $Base 'deploy.conf'

# ---------------------------- 输出 ----------------------------
function W-Step([string]$T) { Write-Host ""; Write-Host "[$T]" -ForegroundColor Cyan }
function W-Ok([string]$T)   { Write-Host "  + $T" -ForegroundColor Green }
function W-Warn([string]$T) { Write-Host "  ! $T" -ForegroundColor Yellow }
function W-Err([string]$T)  { Write-Host "  x $T" -ForegroundColor Red }
function W-Dim([string]$T)  { Write-Host "    $T" -ForegroundColor DarkGray }

function Stop-With([string]$Msg) {
    W-Err $Msg
    Write-Host ""
    throw $Msg
}

# ---------------------------- 配置 ----------------------------
function New-Conf {
    Write-Host ""
    Write-Host " === 首次部署，先填服务器信息 ===" -ForegroundColor Cyan
    Write-Host " (回车用括号里的默认值)" -ForegroundColor DarkGray
    Write-Host ""

    $h = Read-Host " 服务器地址（IP 或域名）"
    if (-not $h) { Stop-With "服务器地址不能为空" }

    $u = Read-Host " SSH 用户名 [pi]"
    if (-not $u) { $u = 'pi' }

    $p = Read-Host " SSH 端口 [22]"
    if (-not $p) { $p = '22' }

    $d = Read-Host " 部署路径 [/var/www/personal-site]"
    if (-not $d) { $d = '/var/www/personal-site' }

    $dm = Read-Host " 站点域名（没绑域名直接回车）"
    $hs = Read-Host " 启用 HTTPS（y/N）"

    $obj = [ordered]@{
        host   = $h
        user   = $u
        port   = [int]$p
        path   = $d
        domain = $dm
        https  = ($hs -match '^[yY]')
        email  = ''
    }
    if ($obj.https) {
        $em = Read-Host " 证书邮箱（用于到期提醒）"
        $obj.email = $em
    }

    $obj | ConvertTo-Json | Set-Content -LiteralPath $ConfPath -Encoding UTF8
    W-Ok "已保存到 deploy.conf"
    return [pscustomobject]$obj
}

function Get-Conf {
    if (-not (Test-Path -LiteralPath $ConfPath)) { return New-Conf }
    try {
        $c = Get-Content -LiteralPath $ConfPath -Raw -Encoding UTF8 | ConvertFrom-Json
    } catch {
        W-Warn "deploy.conf 格式坏了，重新填写"
        return New-Conf
    }
    if (-not $c.host) { return New-Conf }
    return $c
}

function Show-Conf($c) {
    Write-Host ""
    Write-Host " 当前配置（改的话编辑 deploy.conf 或删掉重跑）" -ForegroundColor Cyan
    Write-Host ("   服务器    {0}@{1}:{2}" -f $c.user, $c.host, $c.port)
    Write-Host ("   部署路径  {0}" -f $c.path)
    if ($c.domain) { Write-Host ("   域名      {0}" -f $c.domain) } else { Write-Host "   域名      （未设置，匹配任意域名）" }
    if ($c.https)  { Write-Host ("   HTTPS     启用，邮箱 {0}" -f $c.email) } else { Write-Host "   HTTPS     未启用" }
}

# ---------------------------- 工具检测 ----------------------------
function Get-Tool([string]$Name) {
    $c = Get-Command $Name -ErrorAction SilentlyContinue
    if ($c) { return $c.Source }
    return $null
}

function Assert-DeployTools {
    param([switch]$PackOnly)

    $missing = @()
    if (-not $PackOnly) {
        if (-not (Get-Tool 'ssh')) { $missing += 'ssh' }
        if (-not (Get-Tool 'scp')) { $missing += 'scp' }
    }
    if (-not (Get-Tool 'tar')) { $missing += 'tar' }
    if ($missing.Count -gt 0) {
        W-Err ("缺少命令: " + ($missing -join ', '))
        Write-Host ""
        Write-Host " Windows 10/11 自带 OpenSSH，但可能没启用。开启方法：" -ForegroundColor Yellow
        Write-Host "   设置 → 应用 → 可选功能 → 添加功能" -ForegroundColor Yellow
        Write-Host "   勾选「OpenSSH 客户端」，装完重开一个 PowerShell 窗口" -ForegroundColor Yellow
        throw "缺少必要命令"
    }
}

# ---------------------------- 本地预览 ----------------------------
function Invoke-Local {
    W-Step "本地预览"
    $port = $Port
    $launcher = Join-Path $Base 'start-dev.ps1'

    if (Test-Path -LiteralPath $launcher) {
        W-Dim "调用 start-dev.ps1 $port"
        & powershell -NoProfile -ExecutionPolicy Bypass -File $launcher $port
        W-Ok "已交给 start-dev.ps1 处理"
        return
    }

    $php = Get-Tool 'php'
    if (-not $php) { Stop-With "找不到 php.exe，也没找到 start-dev.ps1" }
    $docRoot = Join-Path $Base 'html'
    if (-not (Test-Path -LiteralPath $docRoot)) { Stop-With "找不到 $docRoot" }

    W-Dim "PHP: $php"
    Start-Process -FilePath $php `
        -ArgumentList '-d', 'upload_max_filesize=150M', '-d', 'post_max_size=160M', `
                      '-S', "127.0.0.1:$port", '-t', $docRoot `
        -WindowStyle Hidden | Out-Null
    Start-Sleep -Milliseconds 900
    W-Ok "http://localhost:$port"
    W-Dim "关闭：taskkill /F /IM php.exe"
}

# ---------------------------- 部署 ----------------------------
function Invoke-Deploy {
    if ($DryRun -and -not (Test-Path -LiteralPath $ConfPath)) {
        # 只想先看看会打包什么时，不用先填服务器信息
        $c = [pscustomobject]@{
            host = '(未配置)'; user = ''; port = 22
            path = '/var/www/personal-site'; domain = ''; https = $false; email = ''
        }
        W-Warn "还没有 deploy.conf，DryRun 用默认路径"
        Assert-DeployTools -PackOnly
    } else {
        $c = Get-Conf
        Show-Conf $c
        Assert-DeployTools
    }

    $sshHost = $c.host
    $sshUser = $c.user
    $sshPort = [int]$c.port
    $remote  = $c.path
    $domain  = $c.domain
    $target  = ("{0}@{1}" -f $sshUser, $sshHost)

    if ($DryRun) {
        W-Step "1/5 检查连通性"
        W-Warn "已跳过（-DryRun 只打包不上传）"
        $firstRun = $false
    } else {
        W-Step "1/5 检查连通性"
        $probe = "echo OK"
        $r = & ssh -p $sshPort -o StrictHostKeyChecking=accept-new -o ConnectTimeout=10 $target $probe 2>&1
        if ($LASTEXITCODE -ne 0) {
            W-Err "连不上 $target"
            W-Dim ($r | Select-Object -First 3 | Out-String).Trim()
            Write-Host ""
            Write-Host " 排查顺序：" -ForegroundColor Yellow
            Write-Host "   1. 服务器开机了吗，IP 对吗" -ForegroundColor Yellow
            Write-Host "   2. sshd 在跑吗：sudo systemctl status ssh" -ForegroundColor Yellow
            Write-Host "   3. 首次连接要输 yes 确认指纹，再输一次密码" -ForegroundColor Yellow
            throw "SSH 连接失败"
        }
        W-Ok "SSH 通了"

        # 远程是否已有数据 —— 决定了要不要一起传 data/
        $hasData = (& ssh -p $sshPort $target "test -f '$remote/html/data/config/config.json' && echo yes || echo no" 2>$null) -join ''
        $firstRun = ($hasData -notmatch 'yes')
        if ($firstRun) {
            W-Warn "服务器上还没有站点数据，本次会连 data/ 一起上传（首次部署）"
        } else {
            W-Ok "服务器已有数据，本次只更新代码，不动 data/ 和数据库"
        }
    }

    $sendData = $WithData -or $firstRun

    # nginx 对 /static/ 是 expires 30d + immutable，改了 CSS/JS 但 URL 不变，
    # 老访客会一直拿缓存里的旧文件。打包前按内容哈希重写 ?v=：
    # 文件没动 → URL 不变，缓存继续命中；文件一动 → URL 变，立刻重新下载。
    W-Step "1.5/5 刷新静态资源版本号"
    $fpScript = Join-Path $Base '_tools\fingerprint_assets.py'
    if (Test-Path -LiteralPath $fpScript) {
        $py = Get-Tool 'python'
        if (-not $py) { $py = Get-Tool 'py' }
        if ($py) {
            & $py $fpScript
            if ($LASTEXITCODE -ne 0) { throw "静态资源版本号刷新失败（脚本退出码 $LASTEXITCODE）" }
        } else {
            W-Warn "没找到 python，跳过静态资源版本号。改过前端的话，老访客可能还在用缓存里的旧 JS/CSS。"
        }
    }

    W-Step "2/5 打包"
    $stamp = Get-Date -Format 'yyyyMMddHHmmss'
    $pkg = Join-Path $env:TEMP ("site_$stamp.tgz")
    $exclFile = Join-Path $env:TEMP ("site_excl_$stamp.txt")

    # Windows 自带的是 bsdtar 3.7，它的 `--exclude 模式` 在这个环境下解析有问题：
    # 会把模式当成待打包路径，报 "Couldn't visit directory"，排除实际不生效。
    # 改用 -X 从清单文件读排除规则，实测正常。
    $patterns = @(
        'html/__diag*.html'
        'html/data/debug_*.log'
        'html/typecho/typecho.db'
        'html/typecho/install'
    )
    if (-not $sendData) {
        $patterns += @(
            'html/data'
            'html/typecho/usr/typecho.db'
            'html/typecho/usr/uploads'
        )
    }
    $patterns | Set-Content -LiteralPath $exclFile -Encoding ASCII

    # 必须切到项目目录再用相对路径：bsdtar 处理带中文的 -C 参数会找不到目录
    Push-Location $Base
    try {
        & tar -czf $pkg -X $exclFile html deploy.sh setup-nginx.sh nginx-blog.conf.example 2>&1 | Out-Null
        $tarCode = $LASTEXITCODE
    } finally {
        Pop-Location
        Remove-Item -LiteralPath $exclFile -Force -ErrorAction SilentlyContinue
    }

    if ($tarCode -ne 0 -or -not (Test-Path -LiteralPath $pkg)) {
        throw "打包失败（tar 返回 $tarCode）"
    }
    $sizeMB = [math]::Round((Get-Item -LiteralPath $pkg).Length / 1MB, 2)
    W-Ok "site_$stamp.tgz  $sizeMB MB"
    if (-not $sendData) { W-Dim "已排除 data/ 与数据库，保护线上内容" }

    if ($DryRun) {
        $list = & tar -tzf $pkg
        W-Step "DryRun：包里到底有什么"
        W-Ok ("条目总数 " + $list.Count)
        $checks = @(
            @{ n = '首页 html/index.html';        p = '^html/index\.html$' },
            @{ n = '前端配置 data/config/config.json'; p = '^html/data/config/config\.json$' },
            @{ n = '数据库 typecho.db';           p = 'typecho\.db$' },
            @{ n = '媒体库 usr/uploads/';         p = '^html/typecho/usr/uploads/' },
            @{ n = '诊断页 __diag';               p = '__diag' },
            @{ n = 'deploy.sh';                   p = '^deploy\.sh$' },
            @{ n = 'setup-nginx.sh';              p = '^setup-nginx\.sh$' }
        )
        foreach ($c in $checks) {
            if ([bool]($list -match $c.p)) { W-Ok ($c.n + " —— 会传") }
            else { W-Dim ($c.n + " —— 不传") }
        }
        W-Dim "包: $pkg"
        return
    }

    W-Step "3/5 上传"
    & ssh -p $sshPort $target "mkdir -p '$remote'" 2>&1 | Out-Null
    & scp -P $sshPort -o StrictHostKeyChecking=accept-new $pkg "${target}:${remote}/_deploy.tgz"
    if ($LASTEXITCODE -ne 0) { throw "上传失败" }
    W-Ok "已传到 ${remote}/_deploy.tgz"

    W-Step "4/5 远程部署"
    W-Dim "如果服务器 sudo 需要密码，接下来会让你输入"
    $deployArgs = "--yes"
    if ($domain) { $deployArgs += " --domain=$domain" }
    if ($c.https -and $domain) {
        $deployArgs += " --https"
        if ($c.email) { $deployArgs += " --email=$($c.email)" }
    }

    $remoteCmd = "cd '$remote' && tar -xzf _deploy.tgz && rm -f _deploy.tgz && " +
                 "chmod +x deploy.sh setup-nginx.sh && sudo bash deploy.sh $deployArgs"

    # -t 强制分配终端：服务器上 sudo 要密码时才能正常弹出提示
    & ssh -p $sshPort -t $target $remoteCmd
    $code = $LASTEXITCODE

    Remove-Item -LiteralPath $pkg -Force -ErrorAction SilentlyContinue

    W-Step "5/5 结果"
    if ($code -ne 0) {
        W-Err "远程部署返回 $code"
        W-Dim "看上面输出里带 x 的检查项，或登录服务器手动跑："
        W-Dim "cd $remote && sudo bash deploy.sh"
        throw "部署未通过自检"
    }

    W-Ok "部署完成"
    Write-Host ""
    if ($domain) {
        $scheme = 'http'
        if ($c.https) { $scheme = 'https' }
        Write-Host ("  访问地址   {0}://{1}/" -f $scheme, $domain) -ForegroundColor Green
        Write-Host ("  管理后台   {0}://{1}/typecho/admin/" -f $scheme, $domain) -ForegroundColor Green
    } else {
        Write-Host ("  访问地址   http://{0}/" -f $sshHost) -ForegroundColor Green
        Write-Host ("  管理后台   http://{0}/typecho/admin/" -f $sshHost) -ForegroundColor Green
    }
    Write-Host ""
    Write-Host " 别忘了（只做一次）：后台 → 设置 → 站点地址 改成真实地址" -ForegroundColor Yellow
    Write-Host ""
}

# ---------------------------- 菜单 ----------------------------
function Show-Menu {
    Write-Host ""
    Write-Host " ========================================" -ForegroundColor Cyan
    Write-Host "  个人网站 · 部署工具" -ForegroundColor Cyan
    Write-Host " ========================================" -ForegroundColor Cyan
    Write-Host "   1  本地预览（起服务）"
    Write-Host "   2  部署到服务器（一键上线）"
    Write-Host "   3  查看服务器配置"
    Write-Host "   0  退出"
    Write-Host ""
    $k = Read-Host " 选择"

    switch ($k) {
        '1' { Invoke-Local }
        '2' { Invoke-Deploy }
        '3' { $c = Get-Conf; Show-Conf $c }
        '0' { return }
        default { W-Warn "没有这个选项" }
    }
}

# ---------------------------- 入口 ----------------------------
Write-Host ""
try {
    switch ($Action) {
        'local'  { Invoke-Local }
        'deploy' { Invoke-Deploy }
        'config' { $c = Get-Conf; Show-Conf $c }
        default  { Show-Menu }
    }
} catch {
    Write-Host ""
    W-Err $_.Exception.Message
    Write-Host ""
    exit 1
}

if ($Action -eq '') {
    Write-Host ""
    Read-Host " 按回车退出" | Out-Null
}
