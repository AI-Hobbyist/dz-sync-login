# AIH UCenter Sync for Discuz! X5

## 安装和切换

1. 将压缩包里的 upload/source/plugin/aih_ucenter_sync/ 复制到 Discuz 同路径，在管理后台安装并启用 **AIH UCenter Sync**。
2. 打开插件设置，填入要同步的站点回调 URL。每行一个完整 HTTPS URL，顺序即浏览器访问顺序。把旧 config/config_discuz_sync.php 中的回调列表迁入设置再移除旧版补丁。REST 和传统通信凭据默认沿用 Discuz 现有设置；如果确实使用独立密钥，在插件目录复制 config.example.php 到 config.local.php 并填写对应项。
3. 保留原有公开地址，让 Nginx 把两个路径内部转给插件。将以下规则放在论坛自己的 server 中，已有的 PHP FastCGI 配置继续处理重写后的 plugin.php。

   ~~~nginx
   location = /api/discuz-sync.php {
       rewrite ^ /plugin.php?id=aih_ucenter_sync:callback last;
   }
   location = /api/discuz-sync-next.php {
       rewrite ^ /plugin.php?id=aih_ucenter_sync:continue last;
   }
   ~~~

   Nginx 会保留原请求的查询参数。子目录安装应给路径和重写目标加上实际目录前缀。其他站的论坛回调仍指向 /api/discuz-sync.php。Discuz 原生 config/config_ucenter.php 和 source/class/uc 客户端仍用于共享 UID、用户资料和头像，继续保留。
4. 如果论坛使用 **UCenter 授权登录**，在 Discuz 后台把该账号接口的授权回调 URL 改为本论坛的 /plugin.php?id=aih_ucenter_sync:oauth，并在 UCenter 的 REST 应用设置中登记同一个完整 URL。插件调用原生账号授权处理，并在登录成功后的重定向中启动逐站同步。
5. 如果已覆盖旧补丁，先备份部署中的旧配置，迁移插件设置。按随包提供的 discuz-restore-core-to-0cad6fc2.patch 恢复本体，或部署干净的官方基线后覆盖插件目录。站点安装配置、数据库和论坛数据继续使用原有记录。部署后清理 Discuz 缓存，再验证插件入口。

## UCenter 传统应用

| 应用用途 | 接口文件名 | 同步登录 | 接受通知 |
| --- | --- | --- | --- |
| 原 Discuz 应用 | uc.php | 否 | 保留原设置 |
| 新增 Discuz 同步应用 | discuz-sync.php | 是 | 否 |

两条记录都使用论坛根 URL。旧应用继续处理原生改名、改密和删用户通知，原 App ID 和密钥仍写在 Discuz 自身配置。把新增应用的 ID 填入插件「传统应用 ID」。新增应用若使用相同通信密钥，插件会从 Discuz 原配置读取；使用独立密钥时，把它放在插件 config.local.php 的 legacy_key。插件的 REST 应用设置与这两条传统应用记录独立。

## 账号规则与验收

- 论坛和外部 UCenter 必须共用同一 UID，且 Discuz 已连接外部 UCenter。同 UID 原位同步资料；异 UID 的同名或同邮箱保留原归属。无本地会员时，开启快速激活且无需注册审核才建档和登录。会员及配套表须使用 InnoDB。
- 旧版采用账号绑定模式的论坛会停止同步并阻止升级。确认论坛会员 UID 与外部 UCenter UID 一致后，在旧版插件设置中切换为「共享 UID」，再执行升级。升级会移除身份模式选项。
- 插件使用 Discuz 核心登录与退出函数。普通网页登录和退出通过插件消息钩子发起同步。需分别验收 Ajax 登录、手机网页和 UCenter 授权回调。
- 验收首次入站建档、已有同 UID 登录、冲突时跳过论坛后继续下一站、普通登录与退出、UCenter 授权登录及最终回跳。有效的 test 签名可直接请求插件回调进行通信探测。

## 外部注册引导

1. 已安装旧版插件的站点覆盖插件目录后，在 Discuz 后台执行插件升级，再打开插件设置。
2. 填入论坛之外的完整 HTTPS 注册地址，启用「外部注册引导」并保存。该选项默认关闭。
3. 以未登录访客点击论坛的「注册」链接，确认跳转到外部注册页。携带激活、邮件注册或 UCenter 续办参数的请求仍交给 Discuz 原有流程。此选项只改变普通注册页面的入口，站内表单提交继续受 Discuz 的注册策略管理。
