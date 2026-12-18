<?php
/**
 * API 文档（Markdown 源）。页面与 .md 下载共用同一份内容。
 */
if (!defined('SL_ROOT')) { exit; }

function sl_api_doc_md() {
    $api = sl_url('api.php');
    $site = sl_site_url();
    $goUrl = sl_short_url('aB3x9Lm', 'go');
    $gUrl = sl_short_url('aB3x9Lm', 'g');
    $sUrl = sl_short_url('aB3x9Lm', 's');
    $tol = (int)sl_store()->getConfig('api_sign_tolerance', 300);
    $siteName = sl_site_name();

    $md = <<<MD
# {$siteName} API 接口文档

把长链接缩短为短链接，支持自定义短码、访问密码、访问上限、有效期、多种跳转方式与三种短链形式。
所有接口使用 API Key + Secret Key 签名鉴权，密钥由管理员在后台创建。

> 接口地址随当前访问域名自动变化，本文展示的即当前站点地址。换域名后无需改任何代码。

## 接口地址

```
POST {$api}
```

- 支持 `POST`（表单 `application/x-www-form-urlencoded` 或 JSON body），也接受 `GET` 查询参数。
- 返回 JSON（UTF-8）。任何情况下都不会混入 PHP 警告或 HTML。
- 成功响应含 `"ok": true`；失败响应含 `"ok": false`、`error`、`code`。

## 公共参数

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| api_key | string | 是 | 后台创建的 API Key |
| timestamp | int | 是 | Unix 时间戳，**秒或毫秒都接受** |
| sign | string | 是 | `md5(api_key + timestamp + secret_key + api_salt)` |
| action | string | 否 | 默认 `create`，见下方动作列表 |
| fields | string | 否 | 指定返回字段，逗号分隔，如 `code,visited,visit_count` |

签名盐 `api_salt` 在后台「系统设置 → 安全与 API」查看，每套系统独立生成。

**签名用的 timestamp 必须与你发送的字符串完全一致**：发秒就用秒算签名，发毫秒就用毫秒算签名，不要换算后再签名。

时间容差当前为 **±{$tol} 秒**（后台可调，0 表示不校验）。

## 0. 服务器对时（time，免签名）

客户端时钟不准会导致 `timestamp_invalid`。先调用本动作拿到服务器时间，再据此计算偏移。

```
curl -X POST "{$api}" -d "action=time"
```

返回：

```
{"ok":true,"timestamp":1767225600,"timestamp_ms":1767225600123,"server_time":"2026-01-01 12:00:00","timezone":"Asia/Shanghai","tolerance":{$tol},"sign_formula":"md5(api_key + timestamp + secret_key + api_salt)"}
```

`ping` 是 `time` 的别名。

## 短链形式（三种）

| style | 形式 | 是否需要伪静态 |
|---|---|---|
| go | {$goUrl} | 否 |
| g | {$gUrl} | 否 |
| s | {$sUrl} | 是 |

- 站点默认形式与启用范围在后台「系统设置 → 短链规则」设置。
- 每个 API 密钥可单独勾选允许的形式（可多选）并指定默认形式。
- `create` 传 `style=go|g|s` 指定本次形式；不传则用密钥默认，再回退站点默认。
- `action=styles` 可查询本密钥当前可用的形式。
- 返回中的 `urls` 字段会给出该短码在所有已启用形式下的完整地址。

## 返回字段自选（fields）

不传 `fields` 时返回该动作的默认字段集；传入后只返回你要的字段。

可用字段：

```
code short_url style urls long_url visits visit_count visited max_visits
status expire_at created_at last_visit_at updated_at has_password redirect_mode note last_ip
```

示例：只要「是否被访问过」和「访问了多少次」

```
-d "action=stats" -d "code=aB3x9Lm" -d "fields=code,visited,visit_count"
```

```
{"code":"aB3x9Lm","visited":true,"visit_count":12}
```

`fields=all` 或 `*` 返回全部字段。需要站点与该密钥都开启「fields 自选」权限。

## 1. 生成短链接（create）

| 参数 | 类型 | 必填 | 说明 |
|---|---|---|---|
| url | string | 是 | 要缩短的 http/https 链接 |
| style | string | 否 | `go` / `g` / `s`，见上表 |
| code | string | 否 | 自定义短码（需密钥权限） |
| password | string | 否 | 访问密码（需密钥权限） |
| max_visits | int | 否 | 最大访问次数，0 不限 |
| expire_min | int | 否 | 有效期（分钟） |
| expire_at | string | 否 | 到期时间 `YYYY-MM-DD HH:MM:SS` |
| exclude | string | 否 | 生成短码时排除的字符 |
| redirect_mode | int | 否 | 0 直接 / 1 HTML / 2 JS / 3 弹窗 / 4 倒计时 |
| redirect_content | string | 否 | 与 redirect_mode 配合的内容 |
| note | string | 否 | 备注，最长 255 字 |
| domain | string | 否 | 来源域名；密钥配置白名单时必填 |

返回：

```
{"code":"aB3x9Lm","short_url":"{$goUrl}","style":"go","visits":0,"visit_count":0,"visited":false,"max_visits":0,"status":"ok","expire_at":null,"created_at":"2026-01-01 12:00:00","last_visit_at":null,"long_url":"https://example.com/very/long/url"}
```

## 2. 检查短码（check）

参数：`code`（或 `short_url`）；可选 `url` 用于探测目标可访问性（需后台开启）。

```
{"ok":true,"available":false,"exists":true,"reason":"Code already in use","code":"aB3x9Lm","visit_count":12,"visited":true,"client_ip":"1.2.3.4","server_time":"2026-01-01 12:00:00","http_code":null,"ping_ms":null}
```

短码已存在时 HTTP 状态为 409，同时给出 `visit_count` 与 `visited`。

## 3. 查询访问情况（stats / visits）

参数：`code` 或 `short_url`（三种形式的完整链接都能识别）。

```
{"code":"aB3x9Lm","short_url":"{$goUrl}","style":"go","visits":12,"visit_count":12,"visited":true,"max_visits":0,"status":"ok","expire_at":null,"created_at":"2026-01-01 12:00:00","last_visit_at":"2026-01-02 09:30:00"}
```

- `visited`：是否被访问过（布尔）
- `visit_count` / `visits`：累计访问次数
- `status`：`ok` / `disabled` / `expired` / `limit` / `banned`

`visits` 与 `stats` 完全等价。

## 4. 链接详情（info）

在 stats 基础上额外返回 `long_url`、`has_password`、`redirect_mode`、`note`、`last_ip`、`urls`、`updated_at`。

## 5. 列出本密钥短链（list）

| 参数 | 说明 |
|---|---|
| limit | 返回条数，默认取后台配置，最大 200 |
| offset | 偏移量，用于翻页 |

```
{"ok":true,"count":2,"limit":50,"offset":0,"links":[{"code":"aB3x9Lm","short_url":"{$goUrl}","visited":true,"visit_count":12,"long_url":"https://example.com/"}]}
```

## 6. 更新短链（update）

用 `code` 或 `short_url` 定位，可更新：`url`、`max_visits`、`expire_min`、`expire_at`、`password`、`note`、`status`、`redirect_mode`、`redirect_content`。

只能操作本密钥创建的短链。`status=0` 停用，`status=1` 启用。

## 7. 删除短链（delete）

```
{"ok":true,"deleted":true,"code":"aB3x9Lm"}
```

删除后再查返回 404 `not_found`。

## 8. 查询可用形式（styles）

```
{"ok":true,"default":"go","styles":[{"style":"go","pattern":"{$goUrl}"},{"style":"g","pattern":"{$gUrl}"}]}
```

## 调用示例

把 `YOUR_API_KEY`、`YOUR_SECRET_KEY`、`YOUR_SIGN_SALT` 换成后台显示的真实值。

### Shell / cURL

```bash
API="{$api}"
KEY="YOUR_API_KEY"
SECRET="YOUR_SECRET_KEY"
SALT="YOUR_SIGN_SALT"

TS=\$(date +%s)
SIGN=\$(printf '%s' "\${KEY}\${TS}\${SECRET}\${SALT}" | md5sum | cut -d' ' -f1)

curl -sS -X POST "\$API" \\
  --data-urlencode "api_key=\$KEY" \\
  --data-urlencode "timestamp=\$TS" \\
  --data-urlencode "sign=\$SIGN" \\
  --data-urlencode "action=create" \\
  --data-urlencode "style=go" \\
  --data-urlencode "fields=code,short_url,visited,visit_count" \\
  --data-urlencode "url=https://example.com/very/long/url"
```

macOS 把 `md5sum | cut -d' ' -f1` 换成 `md5 -q`。

### PHP

```php
<?php
\$api    = '{$api}';
\$key    = 'YOUR_API_KEY';
\$secret = 'YOUR_SECRET_KEY';
\$salt   = 'YOUR_SIGN_SALT';

\$ts   = (string)time();
\$sign = md5(\$key . \$ts . \$secret . \$salt);

\$data = array(
    'api_key'   => \$key,
    'timestamp' => \$ts,
    'sign'      => \$sign,
    'action'    => 'create',
    'style'     => 'go',
    'fields'    => 'code,short_url,visited,visit_count',
    'url'       => 'https://example.com/very/long/url',
);

\$ch = curl_init(\$api);
curl_setopt(\$ch, CURLOPT_POST, true);
curl_setopt(\$ch, CURLOPT_POSTFIELDS, http_build_query(\$data));
curl_setopt(\$ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt(\$ch, CURLOPT_TIMEOUT, 15);
\$res = curl_exec(\$ch);
curl_close(\$ch);

\$out = json_decode(\$res, true);
if (isset(\$out['short_url'])) {
    echo \$out['short_url'];
} else {
    echo isset(\$out['error']) ? \$out['error'] : '未知错误';
}
```

### Python

```python
import hashlib, time, requests

API    = "{$api}"
KEY    = "YOUR_API_KEY"
SECRET = "YOUR_SECRET_KEY"
SALT   = "YOUR_SIGN_SALT"

ts   = str(int(time.time()))
sign = hashlib.md5((KEY + ts + SECRET + SALT).encode("utf-8")).hexdigest()

data = {
    "api_key": KEY, "timestamp": ts, "sign": sign,
    "action": "create", "style": "go",
    "fields": "code,short_url,visited,visit_count",
    "url": "https://example.com/very/long/url",
}
r = requests.post(API, data=data, timeout=15).json()
print(r.get("short_url") or r.get("error"))
```

时钟不准时先对时：

```python
srv = requests.post(API, data={"action": "time"}, timeout=10).json()
offset = srv["timestamp"] - int(time.time())
ts = str(int(time.time()) + offset)
```

### Node.js

```javascript
const crypto = require('crypto');
const https = require('https');
const querystring = require('querystring');

const API = '{$api}';
const KEY = 'YOUR_API_KEY';
const SECRET = 'YOUR_SECRET_KEY';
const SALT = 'YOUR_SIGN_SALT';

const ts = String(Math.floor(Date.now() / 1000));
const sign = crypto.createHash('md5').update(KEY + ts + SECRET + SALT).digest('hex');

const body = querystring.stringify({
  api_key: KEY, timestamp: ts, sign: sign,
  action: 'create', style: 'go',
  fields: 'code,short_url,visited,visit_count',
  url: 'https://example.com/very/long/url'
});

const u = new URL(API);
const req = https.request({
  hostname: u.hostname, port: u.port || 443, path: u.pathname,
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    'Content-Length': Buffer.byteLength(body)
  }
}, function (res) {
  let buf = '';
  res.on('data', function (c) { buf += c; });
  res.on('end', function () {
    const out = JSON.parse(buf);
    console.log(out.short_url || out.error);
  });
});
req.write(body);
req.end();
```

### 浏览器 JavaScript

```javascript
function md5(s) { /* 引入任意 md5 实现，如 blueimp-md5 */ }

var ts = String(Math.floor(Date.now() / 1000));
var sign = md5(KEY + ts + SECRET + SALT);

var form = new URLSearchParams();
form.append('api_key', KEY);
form.append('timestamp', ts);
form.append('sign', sign);
form.append('action', 'stats');
form.append('code', 'aB3x9Lm');
form.append('fields', 'visited,visit_count');

fetch('{$api}', { method: 'POST', body: form })
  .then(function (r) { return r.json(); })
  .then(function (d) { console.log(d.visited, d.visit_count); });
```

浏览器端会暴露 Secret，仅建议在内网或可信页面使用；公开页面请由自己的服务端代签。

## 短码长度权限

每个密钥可勾选多个长度区间，自定义短码必须落在允许区间内。

| 编号 | 长度 |
|---|---|
| 0 | 1-6 位 |
| 1 | 7-8 位（默认） |
| 2 | 9-16 位 |
| 3 | 17-32 位 |
| 4 | 33-64 位 |
| 5 | 65-128 位 |
| 6 | 129-190 位 |

## 常见错误

| code | 含义 | 处理 |
|---|---|---|
| missing_params | 缺少 api_key / timestamp / sign | 补齐公共参数 |
| timestamp_format | 时间戳不是纯数字 | 传秒或毫秒整数 |
| timestamp_invalid | 与服务器时间差超过容差 | 先调 `action=time` 对时，响应里带 `diff_seconds` |
| invalid_sign | 签名不匹配 | 检查拼接顺序与盐值，签名用的时间戳要与发送值一致 |
| invalid_key | API Key 不存在 | 核对后台密钥 |
| key_disabled / key_banned / key_expired | 密钥被停用 / 封禁 / 过期 | 联系管理员 |
| origin_denied | 来源域名不在白名单 | 传 `domain` 或调整白名单 |
| invalid_url | 链接格式错误 | 必须 http/https |
| target_blacklisted | 目标域名命中黑名单 | 更换目标 |
| style_denied | 该密钥不允许此形式 | 用 `action=styles` 查可用形式 |
| custom_code_denied | 无自定义短码权限 | 联系管理员 |
| not_found | 短链不存在或不属于本密钥 | 只能操作自己创建的短链 |
| rate_limit | 超出频率限制 | 稍后重试 |

## 邮件模板占位符

`{name}` 名称、`{api_key}` API Key、`{secret_key}` Secret、`{expire}` 到期时间、`{days}` 剩余天数、`{site}` 站点地址、`{domain}` 当前域名。
所有邮件正文都会自动追加当前域名与站点地址。
MD;
    return $md;
}