@echo off
chcp 65001 >nul
title 个人网站 - PHP 开发服务器

rem ============================================================
rem  个人网站 - 本地开发服务器（PHP 内置服务器）
rem   · 网站根目录 = 本脚本所在目录\html —— 自动识别，可整体移动/重命名
rem   · PHP 位置自动查找：常见安装路径 -^> 系统 PATH
rem   · 用法：start-dev.bat [端口]      默认 8080
rem ============================================================

rem ---- 1. 解析网站根目录（以本脚本所在位置为准）----
set "BASE=%~dp0"
if "%BASE:~-1%"=="\" set "BASE=%BASE:~0,-1%"
set "DOCROOT=%BASE%\html"

rem ---- 2. 解析端口 ----
set "PORT=%~1"
if "%PORT%"=="" set "PORT=8080"

rem ---- 3. 自动查找 php.exe ----
set "PHPEXE="
for %%P in (
    "F:\php\php.exe"
    "%ProgramFiles%\PHP\php.exe"
    "C:\php\php.exe"
    "C:\xampp\php\php.exe"
) do (
    if not defined PHPEXE if exist "%%~P" set "PHPEXE=%%~P"
)
if not defined PHPEXE (
    for /f "delims=" %%P in ('where php 2^>nul') do (
        if not defined PHPEXE set "PHPEXE=%%P"
    )
)

echo.
echo  === 个人网站 - 开发服务器 ===
echo.
echo    脚本目录  : %BASE%
echo    网站根目录: %DOCROOT%
echo    PHP       : %PHPEXE%
echo    端口      : %PORT%
echo.

rem ---- 4. 环境校验 ----
if not exist "%DOCROOT%\index.html" (
    echo  [X] 找不到网站根目录
    echo      期望路径: %DOCROOT%
    echo      请确认 start-dev.bat 与 html 文件夹在同一目录下。
    echo.
    pause
    exit /b 1
)
if not defined PHPEXE (
    echo  [X] 找不到 php.exe
    echo      请安装 PHP 7.4+ 并加入系统 PATH，或放到 F:\php\php.exe
    echo.
    pause
    exit /b 1
)

rem ---- 5. 端口占用检查 ----
netstat -ano 2>nul | findstr /i /c:"LISTENING" | findstr /c:":%PORT% " >nul 2>nul
if not errorlevel 1 (
    echo  [!] 端口 %PORT% 已被占用，服务器可能已经在运行。
    echo      直接访问: http://localhost:%PORT%
    echo.
    pause
    exit /b 1
)

rem ---- 6. 启动（独立窗口）----
start "PHP-Server" "%PHPEXE%" -d upload_max_filesize=150M -d post_max_size=160M -S 127.0.0.1:%PORT% -t "%DOCROOT%"

echo  [OK] 服务器已启动（独立窗口运行）
echo       访问:     http://localhost:%PORT%
echo       管理后台: http://localhost:%PORT%/typecho/admin/
echo.
echo  关闭方法：关闭弹出的 PHP-Server 窗口
echo.
pause
