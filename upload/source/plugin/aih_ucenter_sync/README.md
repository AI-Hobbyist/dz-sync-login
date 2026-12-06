# AIH UCenter Sync for Discuz! X5

## 安装和切换

1. 将压缩包里的 upload/source/plugin/aih_ucenter_sync/ 复制到 Discuz 同路径，在管理后台安装并启用 **AIH UCenter Sync**。
2. 打开插件设置，填入身份模式和要同步的站点回调 URL。每行一个完整 HTTPS URL，顺序即浏览器访问顺序。把旧 config/config_discuz_sync.php 中的值迁入设置再移除旧版补丁。REST 和传统通信凭据默认沿用 Discuz 现有设置；如果确实使用独立密钥，在插件目录复制 config.example.php 到 config.local.php 并填写对应项。
3. 保留原有公开地址，让 Nginx 把两个路径内部转给插件。将以下规则放在论坛自己的 server 中，已有的 PHP FastCGI 配置继续处理重写后的 plugin.php。

   ~~~nginx
   location = /api/discuz-sync.php {
       rewrite ^ /plugin.php?id=aih_ucenter_sync:callback last;
   }
   location = /api/discuz-sync-next.php {
       rewrite ^ /plugin.php?id=aih_ucenter_sync:continue last;
   }
   ~~~

   Nginx 会保留原请求的查询参数。子目录安装应给路径和重写目标加上实际目录前缀。保留 UCenter 传统应用登记的 /api/discuz-sync.php 和其他站的回调配置。
4. 如果论坛使用 **UCenter 授权登录**，在 Discuz 后台把该账号接口的授权回调 URL 改为本论坛的 /plugin.php?id=aih_ucenter_sync:oauth，并在 UCenter 的 REST 应用设置中登记同一个完整 URL。插件调用原生账号授权处理，并在登录成功后的重定向中启动逐站同步。
5. 如果已覆盖旧补丁，先备份部署中的旧配置，迁移插件设置。按随包提供的 discuz-restore-core-to-0cad6fc2.patch 恢复本体，或部署干净的官方基线后覆盖插件目录。站点安装配置、数据库和论坛数据继续使用原有记录。部署后清理 Discuz 缓存，再验证插件入口。

## 账号规则与验收

- shared_uid 适用于论坛和外部 UCenter 共享 UID 的传统模式。同 UID 原位同步资料；异 UID 的同名或同邮箱保留原归属。无本地会员时，开启快速激活且无需注册审核才建档和登录。会员及配套表须使用 InnoDB。
- bound 使用 Discuz 既有 UCenter 账号绑定关系。
- 插件使用 Discuz 核心登录与退出函数。普通网页登录和退出通过插件消息钩子发起同步。需分别验收 Ajax 登录、手机网页和 UCenter 授权回调。
- 验收首次入站建档、已有同 UID 登录、冲突时跳过论坛后继续下一站、普通登录与退出、UCenter 授权登录及最终回跳。有效的 test 签名可直接请求插件回调进行通信探测。

## 外部注册引导

1. 已安装 1.0.0 的站点覆盖插件目录后，在 Discuz 后台执行插件升级，再打开插件设置。
2. 填入论坛之外的完整 HTTPS 注册地址，启用「外部注册引导」并保存。该选项默认关闭。
3. 以未登录访客点击论坛的「注册」链接，确认跳转到外部注册页。携带激活、邮件注册或 UCenter 续办参数的请求仍交给 Discuz 原有流程。此选项只改变普通注册页面的入口，站内表单提交继续受 Discuz 的注册策略管理。
