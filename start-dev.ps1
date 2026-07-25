# 本地开发服务器启动脚本（后台运行，独立于控制台）
# 需要 PHP 7.4+ 在系统 PATH 中

$port = 8080
$root = "F:\个人网站\html"
$phpExe = "F:\php\php.exe"
$cmdLine = "$phpExe -d upload_max_filesize=150M -d post_max_size=160M -S localhost:$port -t `"$root`""

# 检查是否已在运行
try {
    $req = [System.Net.WebRequest]::Create("http://localhost:$port/")
    $req.Timeout = 1500
    $req.GetResponse().Close()
    Write-Host "⚠ 服务器已在运行，请访问 http://localhost:$port" -ForegroundColor Yellow
    exit
} catch {}

# 通过 WScript.Shell 启动，完全脱离当前控制台
$wshell = New-Object -ComObject WScript.Shell
$wshell.Run($cmdLine, 0, $false)

Write-Host "✔ 服务器已启动！后台运行中" -ForegroundColor Green
Write-Host "   访问: http://localhost:$port" -ForegroundColor Green
Write-Host "   管理后台: http://localhost:$port/typecho/admin/" -ForegroundColor Green
Write-Host ""
Write-Host "关闭服务器：在任务管理器中结束 php.exe" -ForegroundColor Yellow
