# Linklet v2.2 安装指南（虚拟主机 / 面板 / 服务器）

本文按常见环境给出逐步操作。核心流程一致：**上传 → 访问 install → 五步向导 → 删除 install → 登录后台**。

---

## 0. 上传前的准备

- 解压 `Linklet-v2.2.zip`，得到 `shortlink/` 目录。
- 若部署到根目录，把 `shortlink/` 内的**全部文件**上传到网站根目录（如 `public_html/`、`wwwroot/`）。
- 若部署到子目录，直接上传整个 `shortlink/` 文件夹，并记下子目录名（如 `/sl/`）。
- 确认 `data/` 目录可写（Unix 权限 `755` 或 `775`，属主为 Web 运行用户）。

---

## 0.1 从 2.0 / 2.1 升级

1. 先备份 `config.php` 与 `data/` 目录（MySQL 模式请同时导出数据库）。
2. 用新版文件覆盖旧文件，**保留** `config.php`、`data/`、`install.lock`，不要覆盖或删除。
3. 访问一次站点首页，程序自动完成迁移：
   - 补齐管理员与密钥的新增字段（含可用短链形式、默认形式、返回字段权限）；
   - 旧「伪静态」模式自动映射为 `/s/` 形式，其余映射为 `go.php?c=`；
   - 旧时间容差（分钟）自动换算为秒；
   - 旧首页公告自动转为 Markdown 公告并开启；
   - 数据统计页默认改为不公开，前台只保留「首页 + API 文档」。
4. 登录后台确认版本号显示 2.2.0 即可，无需重新安装。

> 已实测：2.1 文件库覆盖 2.2 后首次访问自动迁移完成，原管理员账号照常登录。

---

## 1. cPanel / DirectAdmin

1. **创建数据库（可选）**
   - cPanel → MySQL Databases：新建数据库（如 `user_linklet`），新建用户并设置密码，把用户加入数据库并授予 ALL PRIVILEGES。
   - 记下完整库名与用户名（面板通常带账号前缀，这是正常的；程序允许任意库名/用户名）。
   - 若主机不允许建库，直接选择“文件存储（无数据库）”模式。
2. **上传**
   - File Manager 进入 `public_html`，上传 zip 并 Extract；或使用 FTP 上传解压后的文件。
3. **安装**
   - 访问 `https://你的域名/install/`。
   - 第 3 步数据库参数：主机一般填 `localhost`；库名、用户名、密码按面板显示填写；表前缀可自定义。
   - 点击“测试连接/权限”，看到绿色通过再下一步。
   - 第 4 步选择短链形式（默认 `go.php?c=`）与前台联系邮箱。
4. **收尾**
   - 安装完成后删除 `install/` 目录；把 `config.php` 权限设为 `644`。
   - 访问 `https://你的域名/admin/` 登录。

> cPanel 的 `.htaccess` 通常自动生效，`/s/abc` 可直接用。若 `/s/` 打不开，在后台取消勾选 `s` 形式，改用 `go.php?c=` 或 `g.php?g=`，这两种不需要伪静态。

---

## 2. 宝塔面板（BT）

1. 新建站点，绑定域名（一级/二级均可），PHP 选择 7.4 或 8.0。
2. 如需数据库：宝塔 → 数据库 → 添加数据库，库名/用户名/密码可自定义；记下信息。
3. 上传源码到站点根目录并解压；确保运行目录为源码根目录（不要多套一层 `shortlink/shortlink`）。
4. 访问 `https://域名/install/` 完成向导。
5. 伪静态（只有启用 `/s/` 形式时才需要）：
   - 站点设置 → 伪静态 → 选择“自定义”，粘贴：

```nginx
location ~ ^/s/([A-Za-z0-9_-]{1,190})/?$ {
    rewrite ^ /go.php?c=$1 last;
}
location ~ ^/(?!admin|assets|install|core|data|rewrite|s)([A-Za-z0-9_-]{1,190})$ {
    rewrite ^ /go.php?c=$1 last;
}
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

   - 子目录安装时把 `/s/` 改为 `/子目录/s/`，其余同理。
   - 不想配伪静态：后台 → 系统设置 → 短链规则 → 取消勾选 `s`，只留 `go` / `g`。
6. 删除 `install/`，设置 `config.php` 只读。
7. 到 **后台 → 工具与环境 → 伪静态自检** 点一次，确认 `/s/` 是否生效。

> 宝塔默认禁用部分函数。若“邮件服务”发信失败，检查 `fsockopen` 是否被禁用；也可添加多个备用邮箱轮询发信。

---

## 3. Nginx（手动配置）

站点配置参考（与 `rewrite/nginx.conf` 一致）：

```nginx
server {
    listen 80;
    server_name s.example.com;
    root /www/wwwroot/shortlink;
    index index.php index.html;

    location ~ ^/(config\.php|data/|core/|rewrite/|admin/inc/) { deny all; }

    # 形式三：/s/短码
    location ~ ^/s/([A-Za-z0-9_-]{1,190})/?$ {
        rewrite ^ /go.php?c=$1 last;
    }

    # 兼容旧版根目录伪静态：/短码
    location ~ ^/(?!admin|assets|install|core|data|rewrite|s)([A-Za-z0-9_-]{1,190})$ {
        rewrite ^ /go.php?c=$1 last;
    }

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.ht { deny all; }
}
```

子目录安装时，把 `location` 前缀改成 `/sl/` 对应规则；或直接只用 `go` / `g` 形式，无需任何重写。

---

## 4. IIS / Windows 虚拟主机

1. 把文件上传到网站根目录，确保 `data/` 有写入权限（IIS_IUSRS 修改权限）。
2. 把 `rewrite/web.config` 复制到根目录（覆盖或合并），其中已包含 `/s/短码` 规则。
3. 主机需安装 **URL Rewrite** 模块；没有模块时在后台取消勾选 `s` 形式。
4. 访问 `/install/` 安装；数据库主机填主机商提供的地址。
5. 安装后删除 `install/`。

---

## 5. 免费虚拟主机（ByetHost 等）

- 多数免费主机支持 PHP + MySQL，但可能禁用 `fsockopen`、`curl`，邮件功能可能不可用。
- 上传后访问 `/install/`；数据库信息在控制面板的 MySQL 页面创建后获得。
- 若无法创建数据库，选择“文件存储”。
- 免费主机常强制广告/限制伪静态，建议只启用 `go` / `g` 两种形式。

---

## 6. 本地测试

```bash
php -S 127.0.0.1:8080 -t shortlink
# 浏览器打开 http://127.0.0.1:8080/install/
```

PHP 内置服务器不读 `.htaccess`，`/s/abc` 需要路由脚本才能生效；`go.php?c=` 与 `g.php?g=` 开箱可用。

---

## 7. 安装向导字段说明

| 步骤 | 字段 | 说明 |
|---|---|---|
| 1 | 环境检测 | PHP 版本、JSON、PDO_MySQL/mysqli、目录权限、安装目录可删 |
| 2 | 存储模式 | `mysql` 数据库 / `file` 文件 |
| 3 | 数据库 | 主机、端口、Socket（可空）、库名、用户名、密码、表前缀、字符集、引擎、自动建库、强制重建 |
| 3 | 文件 | 存储目录（默认 `data`）、强制重建（会备份旧数据文件） |
| 4 | 站点 | 名称（默认 Linklet）、描述、站点地址（`auto` 推荐）、时区、**短链形式 go/g/s**、默认 301/302 |
| 4 | 短码 | 最小/最大长度、字符集、公开创建、算术验证、自定义码/密码/有效期/上限权限 |
| 4 | 管理员 | 用户名、密码（至少 6 位，建议 12 位以上）、确认密码、管理员邮箱、**前台联系邮箱** |
| 5 | 安装 | 生成表/数据、写 `config.php`、写 `install.lock`、安全清单、一键删除 install |

> 第 4 步的所有参数，安装后都能在 **后台 → 系统设置 → 安装参数** 修改；数据库连接参数在同页下方修改（会先真实连通并校验数据表存在）。

---

## 8. 安装后检查清单

- [ ] 前台首页可打开，左上角显示 Linklet 与走秒时间，双击时间能弹出全屏表盘
- [ ] 能创建一条短链并成功跳转；结果卡列出其它已启用形式的地址
- [ ] 后台可登录，仪表盘有数据
- [ ] “工具与环境”全部通过（install 目录显示“已删除”）
- [ ] 若启用 `/s/` 形式，伪静态自检通过；否则已取消勾选 `s`
- [ ] 前台导航只有「首页 + API 文档」，页脚显示 `Powered by Linklet` 与联系邮箱
- [ ] API 文档页能打开，点「下载 Markdown 文档」能保存 `.md`
- [ ] 用 `action=time` 对时后，至少一种客户端语言调用 `create` 成功
- [ ] 修改管理员密码
- [ ] 配置 HTTPS 与备份策略
- [ ] 如用邮件，添加备用邮箱并发送一封测试邮件，确认正文含站点域名

---

## 9. 升级 / 迁移

- **升级**：保留 `config.php` 与 `data/`（或数据库），用新版本文件覆盖，访问首页自动迁移；数据库结构变更前请先备份。
- **迁移**：文件模式复制 `config.php` + `data/db.php`；数据库模式导出/导入数据库并复制 `config.php`。域名变化后把站点地址改为 `auto`。

---

## 10. 故障排查

| 现象 | 排查 |
|---|---|
| 500 | 查看 `data/logs/`；确认 `data/` 可写；临时开 `debug`；老主机可注释 `.htaccess` 的 `Header` 段 |
| `/s/abc` 404 | 重写规则未生效，按本文配置，或后台取消勾选 `s` 改用 `go` / `g` |
| `go.php` / `g.php` 404 | 短码不存在、已封禁、已过期或已达访问上限；到后台短链列表核对 |
| 数据库连接失败 | 主机名/端口/库名/用户/密码；远程数据库需白名单；尝试 `127.0.0.1` 或 Socket |
| 安装卡在第 3 步 | 账号无建表权限；换有权限的库/用户，或选文件模式 |
| 后台登录后立即退出 | Cookie 路径/HTTPS 配置；确认站点地址未固定为错误域名 |
| 中文乱码 | 数据库/表字符集选 `utf8mb4`；页面已统一 UTF-8 |
| 邮件失败 | SMTP 端口与加密方式、`fsockopen` 是否禁用、发件邮箱是否与登录用户一致；添加备用邮箱并设每日上限 |
| API `timestamp_invalid` | 先调 `action=time` 对时；签名用实际发送的时间戳字符串（秒/毫秒都可以，但不能换算后再签名）；必要时调大容差秒数 |
| API `style_denied` | 请求的形式未在站点或该密钥启用；调 `action=styles` 查可用形式 |
| 维护页关不掉 | 后台 → 系统设置 → 基础与外观 → 取消勾选「站点维护」并保存 |
| 时钟不走 / 表盘空白 | 浏览器禁用了 JS 或不支持 canvas；不支持 canvas 时会自动回退为大号数字时间 |

---

如仍无法解决，请提供：PHP 版本、Web 服务器、安装步骤截图、`data/logs/` 最近日志（脱敏后）。