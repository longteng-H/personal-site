# 部署指南 · 从本机到能被访问

> 整理于 2026-11-30。内容对应 `deploy.sh` / `deploy.ps1` / `setup-nginx.sh` / `nginx-blog.conf.example` 与 `README.md` 的实际行为，
> 加上外部资料交叉核对。标注说明：
> **【确定】** = 读过本项目代码/脚本确认；**【经验】** = 社区通用做法，未在本项目实测；**【待测】** = 理论可行但没验证过。

---

## 一、先决定走哪条路

不是"哪个最好"，而是"你手上有什么"。三种形态互斥，选一个就好。

| 形态 | 前提 | 别人访问的地址 | 工作量 | 适合谁 |
|---|---|---|---|---|
| **A. 云服务器** | 买一台境内/境外 VPS + 域名（+ 境内需备案） | `https://域名` 干净地址 | ★ 最小，一条命令 | 想正经上线给别人看 |
| **B. 本地服务器** | 家里有台常开的机器 + 域名托管到 CF | `https://域名` 干净地址 | ★★ 中，多装一个隧道程序 | 手上有闲置设备，不想月付 |
| **C. 安卓手机挂载** | 一台旧安卓机 | `http://手机IP:8080` 或套 CF 隧道 | ★★★ 大，全是手工改 | 折腾着玩 / 临时演示 |

**一个绕不开的硬限制**：服务器在中国大陆 → 80/443 默认被拦截，必须先 ICP 备案。
不想备案就选中国香港 / 新加坡 / 日本节点，或者只做局域网 + 隧道自用。

---

## 二、公网 IP 怎么拿

部署要填的是**服务器的** IP，不是自己电脑的。

| 途径 | 怎么做 | 准确性 |
|---|---|---|
| **云厂商控制台** | 阿里云 ECS → 实例列表「公网 IP」；腾讯云 CVM → 实例列表；轻量应用服务器看「概览」 | 最准，推荐 |
| **登进服务器问出口** | `curl -4 ifconfig.me` | 准（这就是出口地址） |
| **查自己电脑** | PowerShell 里 `curl ifconfig.me` | ❌ 这是你家宽带的，**不要填** |

两个坑：【经验】

- **别把内网 IP 当公网 IP**。`10.x` / `172.16~31.x` / `192.168.x` 都是内网。
- **IP 会变**。没绑「弹性公网 IP」的按量实例，关机再开就换 IP，域名解析随之失效。买的时候勾上固定 IP。

验证：`ping 47.100.23.15` 通就基本可用（部分云默认禁 ICMP，ping 不通也可能正常，直接 `ssh` 试）。

---

## 三、形态 A：云服务器（一键脚本）

### 前置条件

| 项 | 要求 | 不满足会怎样 |
|---|---|---|
| 系统 | **Debian / Ubuntu 系**（脚本只支持 apt） | CentOS / Alpine 直接报错，得走 README「方式三」 |
| 配置 | 1 核 2G 起步 | 编译/并发会吃力 |
| 端口 | 安全组放行 **22 / 80 / 443** | 部署全过但浏览器打不开（最常忘） |
| 域名 | 能配 A 记录 | 只能 `http://IP` 访问 |
| 备案 | 境内服务器必须有 | 80/443 直接被拦 |

### 步骤

**1. 确认能连上**

```bash
ssh root@你的服务器IP
```

Ubuntu 镜像默认用户常是 `ubuntu`，能登上哪个用哪个。`exit` 退出。

**2. 域名解析**

域名服务商 DNS 加 **A 记录**：主机记录 `@` → 值填服务器 IP。要 `www` 再加一条。

**3. 跑部署（Windows 本机）**

双击 `deploy.bat`，或：

```powershell
cd "F:\ai开发\个人网站"
.\deploy.ps1 deploy
```

首次运行问 6 个问题：

| 它问的 | 填什么 |
|---|---|
| 服务器地址 | 公网 IP，如 `47.100.xx.xx` |
| SSH 用户名 [pi] | `root` 或 `ubuntu`（**别用默认 pi**，那是树莓派） |
| SSH 端口 [22] | 回车 |
| 部署路径 [/var/www/personal-site] | 回车 |
| 站点域名 | 你的域名，如 `blog.example.com` |
| 启用 HTTPS（y/N） | 域名已解析好填 `y`，否则 `N` |

答案存进 `deploy.conf`，以后不再问（该文件已 gitignore）。

过程中可能被问：
- 首次连陌生主机 `yes/no` → 输 **yes**
- 服务器 sudo 要密码 → 输 SSH 密码

**流程**：打包 → 上传 → 远程装依赖（nginx + php-fpm + 6 个扩展）→ 配 nginx → 设权限 → 证书 → 五项自检。

### 部署完必做

1. 进 `http://域名/typecho/admin/` 登录（默认 `admin` / `admin123`）
2. **设置 → 基本设置 → 站点地址** 改成 `https://域名/typecho/`
   —— 不改的话登录后会被往 `localhost` 跳。改完当前会话失效，重登一次。
3. **改掉默认密码**。默认密码上线等于没锁门。

---

## 四、形态 B：本地服务器 + Cloudflare Tunnel

隧道原理：从**内网主动发起**一条连接到 CF，外部请求从这条连接进来。
所以不需要公网 IP、不需要开端口，80 被封也不影响。

### 前置

1. 域名 NS 托管到 Cloudflare（免费版够）
2. 站点已在本机跑起来，`http://127.0.0.1` 能看到首页

### 步骤

**1. 域名搬到 CF**

Add a site → 输域名 → 选 Free → CF 给两个 NS 地址（形如 `ada.ns.cloudflare.com`）→
回域名注册商改 DNS 服务器 → 等状态从 Pending 变 **Active**（几分钟到几小时）。
改 NS 后原来注册商那边的 A 记录失效，属正常。

**2. 装 cloudflared（Debian/Ubuntu）**

```bash
sudo mkdir -p --mode=0755 /usr/share/keyrings
curl -fsSL https://pkg.cloudflare.com/cloudflare-main.gpg | sudo tee /usr/share/keyrings/cloudflare-main.gpg >/dev/null
echo 'deb [signed-by=/usr/share/keyrings/cloudflare-main.gpg] https://pkg.cloudflare.com/cloudflared any main' | sudo tee /etc/apt/sources.list.d/cloudflared.list
sudo apt update && sudo apt install -y cloudflared
```

先看架构：`uname -m`。`x86_64` = Intel/AMD，`aarch64` = ARM。

**3. 登录 + 建隧道（用 root 做，否则装服务时找不到凭据）**

```bash
sudo -i
cloudflared tunnel login
```

会打印 `https://dash.cloudflare.com/argotunnel?callback=...`。服务器没浏览器没关系——
把网址复制到自己电脑浏览器打开，选域名，授权。

```bash
cloudflared tunnel create myblog
```

返回一个 UUID，并在 `/root/.cloudflared/` 生成同名 json 凭据。

**4. 写配置 `/root/.cloudflared/config.yml`**

```yaml
tunnel: 填刚才的UUID
credentials-file: /root/.cloudflared/填刚才的UUID.json

ingress:
  - hostname: blog.example.com
    service: http://localhost:80
  - service: http_status:404
```

注意：

- 两处 UUID 都要换成真的
- `service` 填**网站实际在跑的地址**。`php -S` 跑在 8080 就写 `http://localhost:8080`
- 最后一行必须是兜底规则 `http_status:404`（漏了这条 `cloudflared` 会拒绝启动）

**5. 绑 DNS**

```bash
cloudflared tunnel route dns myblog blog.example.com
```

**6. 先手动跑一次验证**

```bash
cloudflared tunnel run myblog
```

浏览器开 `https://blog.example.com`，通了 `Ctrl+C` 停。

**7. 装成服务**

```bash
cloudflared service install
systemctl enable --now cloudflared
systemctl status cloudflared
```

看到 `active (running)` 就行。

**8. CF 后台两个设置**

- SSL/TLS → Overview → 加密模式选 **Full**（选 Flexible 会重定向死循环）
- SSL/TLS → Edge Certificates → 打开 **Always Use HTTPS**

### 三个坑【经验】

| 坑 | 说明 |
|---|---|
| **100MB 上传上限** | CF 免费版单次上传 100MB。本项目后台限制 150MB，超了会被 CDN 挡回，报错看起来像服务器问题 |
| **国内速度一般** | 免费节点在境外，动态壁纸这类吃带宽的会明显慢 |
| **不等于免备案** | 隧道只绕开端口限制，不改变备案义务 |

---

## 五、形态 C：安卓手机挂载

### 先分清"挂载"是哪种

| 方式 | 例子 | 与真机 Linux 的差异 |
|---|---|---|
| **Termux 直接装** | `pkg install nginx php-fpm` | 差异最大：包路径在 `$PREFIX`，配置在 `~/.termux` 下 |
| **proot 挂完整发行版** | Termux + `proot-distro`、AndroLinux、AidLux | **命令层几乎一样**：`apt install` 可用，`/etc/nginx` 路径对 |
| **root 后 chroot** | Linux Deploy（需手机 root） | 最接近真机，门槛最高 |

### 关键误区：那个 root 是假的

proot 里 `whoami` 显示 `root`、`apt install` 不用 sudo，**但绑 80 端口仍然失败**——
内核看到的 uid 还是 App 的普通用户身份。这跟"以 root 运行"不是一回事。

⇒ **端口只能用 8080 以上。**

### 五个必踩的点

| # | 现象 | 原因 / 对策 |
|---|---|---|
| 1 | `systemctl` 报 unit not found | proot 无 systemd。手动起，或写 `~/.termux/boot/start.sh`（需 Termux:Boot）。崩了不会自动重启 |
| 2 | 502 / Permission denied | `chown www-data` 在 proot 里是**假的**，文件属主永远是当前用户。php-fpm 的 pool user 必须改成自己 |
| 3 | Typecho 随机写入失败 | 目录放在 `/sdcard`（FUSE 文件系统，无权限位、不支持符号链接、SQLite 锁不住）。**必须放 Termux 私有目录** `~/` |
| 4 | 页面报类未找到 | PHP 扩展要逐个确认。本项目 6 个：`sqlite3`（**不是 `pdo_sqlite`**）、`curl`、`mbstring`、`zip`、`xml`、`gd`。装完跑 `php -m` 对一遍 |
| 5 | 锁屏后网站断了 | 系统回收进程。需 `termux-wake-lock` + 关电池优化 + 最近任务锁定。即便如此长期在线仍不稳 |

### 本项目的 `deploy.sh` 不能直接用

它开头检测 apt 系发行版、调 `systemctl`、`chown www-data`、写 `/var/www/` —— 这四件事在安卓全不成立。
要手工改的地方（只改配置，**不改代码**）：

| 改哪里 | 从 | 改成 |
|---|---|---|
| nginx `root` | `/var/www/personal-site/html` | Termux 里项目的实际路径 |
| `listen` | `80` | `8080` |
| `fastcgi_pass` | `unix:/run/php/php-fpm.sock` | `$PREFIX/var/run/` 下的实际 socket |
| 目录权限 | `chown www-data` | 用 `chmod` 给 `data/`、`tools/`、`typecho/usr/` 写权限 |

nginx 安全规则本身可以照抄，只是路径要换。

### 外网访问反而简单

Termux 里下 `cloudflared` 的 `linux-arm64` 二进制，`chmod +x` 直接用，命令和第四节完全一样。
**不需要公网 IP，不受 80 被封影响**，是手机当服务器最省事的出口。【待测】

---

## 六、上线后验证清单

| 检查 | 地址 | 期望 |
|---|---|---|
| 首页 | `http://域名/` | 四张卡（博客/相册/开源/百宝箱）、贡献图、语录正常 |
| 后台 | `http://域名/typecho/admin/` | 能登录 |
| **数据库保护** | `http://域名/typecho/usr/typecho.db` | **403**（返回 200 就是严重漏洞，整库可下载） |
| 静态资源 | 首页任一 `?v=` 地址 | 200 |
| 壁纸 | 切明暗 | 暗黑洞 / 亮焦散，无白块 |

`deploy.sh` 结尾会打一份带 ✓/✗ 的五项自检。

---

## 七、这个项目特有的注意点

1. **首次部署连 `data/` 和数据库一起传**（带你本地内容）。之后只更新代码，不动线上数据和 `uploads/`。强推数据加 `-WithData`。
2. **不要只手动传 `html/`**。服务器要跑 `deploy.sh`，它依赖同目录的 `setup-nginx.sh`；两者分开传会报错。
3. **`html/data/` 绝不能设 `deny all`**。头图、相册、壁纸是前端直读的。脚本只挡了 `data/github/`、`*.log|pem|txt`、`data/bilibili/stats.json`。
4. **`/typecho/usr/` 不能整目录 deny** —— uploads 图片、AdminSkin 的 CSS 要能取。脚本用的是「内层 deny `.db*` 和 `.php`」。
5. **国内访问 GitHub API 慢**，首页贡献图和开源列表可能空。不影响主体；介意就换境外节点，或后台把缓存 TTL 调长。
6. **改了 CSS/JS 再部署**，`deploy.ps1` 会自动跑 `_tools/fingerprint_assets.py` 更新 `?v=`。
   **手动 scp 传文件**时必须自己跑一次，否则老访客拿的还是旧资源（`/static/` 是 30d + immutable）。
7. **数据库带不带都行**。仓库里有一份空白模板 `html/typecho/usr/typecho-default.db`，`config.inc.php` 会在 `typecho.db` 缺失（或小于 10KB）时自动复制过去。所以「只传代码」也能得到一个能登录的空站（`admin` / `admin123`，插件已启用）；想带上自己的文章，就用 `-WithData` 把 `typecho.db` 一起传。

---

## 八、权限速查（Linux 服务器）

| 目录 | 需要写权限 | 说明 |
|---|---|---|
| `html/data/` | ✅ | 配置、头像、相册、壁纸部署、GitHub 缓存 |
| `html/tools/` | ✅ | 后台上传工具包解压 |
| `html/typecho/usr/` | ✅ | uploads、插件 |
| `html/wallpapers/` | ✅ | 后台上传自定义壁纸 |
| 其余 | ❌ | 只读即可 |

PHP 扩展：`sqlite3`（**不是 `pdo_sqlite`**）、`curl`、`mbstring`、`zip`、`xml`、`gd` —— 这 6 个正是 `deploy.sh` 逐个检测并补装的。
`json`、`fileinfo` 一般随 `php-fpm` 内置，不必单独装。

自查命令：`php -m | grep -ix "sqlite3\|curl\|mbstring\|zip\|xml\|gd"`

---

## 九、选型结论

- **要给别人看、要稳定** → A，一条命令，别折腾。
- **手上有闲置机器、不想月付、域名已在 CF** → B，多装一个守护进程而已。
- **只有一台旧手机** → C，能跑但别当生产环境：改端口、改 socket、改运行用户三处手工活，加上锁屏保活问题。

三种形态**网站代码一行都不用改**。差别全在"用什么身份跑、监听哪个端口、文件放在哪"。
