# AIH UCenter Sync for Discuz! X5

## 安装和切换

1. 将压缩包里的 upload/source/plugin/aih_ucenter_sync/ 复制到 Discuz 同路径，在管理后台安装并启用 **AIH UCenter Sync**。
2. 打开插件设置，填入要同步的站点回调 URL。每行一个完整 HTTPS URL，顺序即浏览器访问顺序。把旧 config/config_discuz_sync.php 中的回调列表迁入设置再移除旧版补丁。传统 App ID 和通信密钥直接使用 Discuz 配置。REST 默认使用 Discuz 现有设置，独立 REST Secret 可填写在插件 config.local.php 中。
3. 在 Nginx 的 http 中添加分流规则。原生通知和普通 UCenter 通信探测继续访问 Discuz 的 uc.php。

   ~~~nginx
   map "$request_method:$uri:$arg_start:$arg_return_path" $aih_ucenter_route {
       default "";
       ~^GET:/api/uc\.php:[^:]+: start;
       ~^GET:/api/uc\.php::.+ callback;
   }
   ~~~

   在论坛的 server 中加入以下规则。现有 PHP FastCGI 配置继续处理 uc.php 和重写后的 plugin.php。

   ~~~nginx
   if ($aih_ucenter_route = start) {
       rewrite ^/api/uc\.php$ "/plugin.php?id=aih_ucenter_sync:callback&start=$arg_start?" last;
   }
   if ($aih_ucenter_route = callback) {
       rewrite ^/api/uc\.php$ "/plugin.php?id=aih_ucenter_sync:callback&code=$arg_code&time=$arg_time&return_path=$arg_return_path&_ucenter_direct=$arg__ucenter_direct?" last;
   }
   location = /api/discuz-sync-next.php {
       rewrite ^ "/plugin.php?id=aih_ucenter_sync:continue?" last;
   }
   ~~~

   子目录安装应给匹配路径和重写目标加上实际目录前缀。其他站的论坛回调填写论坛根 URL 加 /api/uc.php。Discuz 原生 config/config_ucenter.php 和 source/class/uc 客户端继续保留。
4. 如果论坛使用 **UCenter 授权登录**，在 Discuz 后台把该账号接口的授权回调 URL 改为本论坛的 /plugin.php?id=aih_ucenter_sync:oauth，并在 UCenter 的 REST 应用设置中登记同一个完整 URL。插件调用原生账号授权处理，并在登录成功后的重定向中启动逐站同步。
5. 如果已覆盖旧补丁，先备份部署中的旧配置，迁移插件设置。按随包提供的 discuz-restore-core-to-0cad6fc2.patch 恢复本体，或部署干净的官方基线后覆盖插件目录。站点安装配置、数据库和论坛数据继续使用原有记录。部署后清理 Discuz 缓存，再验证插件入口。

## UCenter 传统应用

沿用原 Discuz 应用、论坛根 URL、App ID、通信密钥和通知设置。接口文件名填 uc.php，并开启同步登录。若已按旧版说明另建同步应用，关闭额外应用的同步登录；此前若关闭了原应用的同步登录，将其重新开启。插件后台不再单独配置传统应用 ID。改名、改密和删用户通知继续由原生接口处理。

## 账号规则与验收

- 论坛和外部 UCenter 必须共用同一 UID，且 Discuz 已连接外部 UCenter。同 UID 原位同步资料；异 UID 的同名或同邮箱保留原归属。无本地会员时，开启快速激活且无需注册审核才建档和登录。会员及配套表须使用 InnoDB。
- 旧版采用账号绑定模式的论坛会停止同步并阻止升级。确认论坛会员 UID 与外部 UCenter UID 一致后，在旧版插件设置中切换为「共享 UID」，再执行升级。升级会移除身份模式选项。
- 插件使用 Discuz 核心登录与退出函数。普通网页登录和退出通过插件消息钩子发起同步。需分别验收 Ajax 登录、手机网页和 UCenter 授权回调。
- 验收原生 UCenter 通信探测、首次入站建档、已有同 UID 登录、冲突后续接、普通登录与退出、UCenter 授权登录及最终回跳。

## 外部注册引导

1. 已安装旧版插件的站点覆盖插件目录后，在 Discuz 后台执行插件升级，再打开插件设置。
2. 填入论坛之外的完整 HTTPS 注册地址，启用「外部注册引导」并保存。该选项默认关闭。
3. 以未登录访客点击论坛的「注册」链接，确认跳转到外部注册页。携带激活、邮件注册或 UCenter 续办参数的请求仍交给 Discuz 原有流程。此选项只改变普通注册页面的入口，站内表单提交继续受 Discuz 的注册策略管理。
