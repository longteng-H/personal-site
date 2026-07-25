CreateObject("WScript.Shell").Run "F:\php\php.exe -d upload_max_filesize=150M -d post_max_size=160M -S localhost:8080 -t ""F:\个人网站\html""", 0, False
