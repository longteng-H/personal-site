@echo off
chcp 65001 >nul
title 个人网站 - PHP 开发服务器

echo === 个人网站 - 开发服务器 ===
echo.
echo 正在启动 PHP 内置服务器...
echo.

start "PHP-Server" "F:\php\php.exe" -d upload_max_filesize=150M -d post_max_size=160M -S localhost:8080 -t "F:\个人网站\html"

echo ✔ 服务器已启动！
echo   访问: http://localhost:8080
echo   管理后台: http://localhost:8080/typecho/admin/
echo.
echo 关闭方法：关闭弹出的 PHP 命令行窗口
echo.
pause
