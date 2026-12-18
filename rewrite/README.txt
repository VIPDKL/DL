短链系统 伪静态规则说明
========================

1. Apache
   使用根目录的 .htaccess（已内置），一般无需修改。
   若主机不允许 .htaccess 的 RewriteRule，可在面板中把“伪静态”设置为自定义：
   RewriteRule ^([A-Za-z0-9_-]{1,190})$ go.php?c=$1 [L,QSA]

2. Nginx / 宝塔面板
   复制 nginx.conf 中 location 段到站点配置，重载 Nginx。
   子目录安装时，把 location 的匹配路径改为对应子目录。

3. IIS / Windows 虚拟主机
   复制 web.config 到网站根目录；需主机支持 URL Rewrite 模块。
   若无法安装模块，请在后台把“短链形式”改为“查询参数”。

4. 无法使用伪静态时
   后台 → 系统设置 → 基础设置 → 短链形式 → 查询参数，
   短链会变成 https://你的域名/go.php?c=abc，功能完全一致。

5. 自检
   后台 → 工具与环境 → 开始伪静态自检，可验证规则是否生效。
