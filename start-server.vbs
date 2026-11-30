' ============================================================
'  个人网站 - 无窗口后台启动开发服务器
'
'  本脚本只做一件事：定位同目录下的 start-dev.ps1 并静默调用它。
'  所有逻辑（网站根目录识别、PHP 自动查找、端口占用检查、
'  隐藏窗口常驻）都在 start-dev.ps1 里，本文件不重复实现。
'
'  路径是动态识别的 —— 整个项目文件夹可以任意移动/重命名。
'
'  需要看详细输出时，请改用 start-dev.bat（会显示完整诊断信息）。
' ============================================================

CreateObject("WScript.Shell").Run _
    "powershell.exe -NoProfile -ExecutionPolicy Bypass -File """ & _
    CreateObject("Scripting.FileSystemObject").GetParentFolderName(WScript.ScriptFullName) & _
    "\start-dev.ps1""", 0, False
