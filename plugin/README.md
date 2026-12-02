# MaplePass x 独角数卡 (Dujiaoka) 自动化出卡插件包

本插件包专为使用**独角数卡 (Dujiaoka)**的站长设计。  
无需修改独角数卡任何核心源码，只需将 `maplepass_hook.php` 丢进 `public/` 目录，即可实现：
> **终端买家付款 ➔ 独角数卡自动触发回调 ➔ 秒级调用 MaplePass API 扣款提卡 ➔ 自动回写卡密并在独角数卡前台显示！**
> 
> **实现 0 囤货、0 垫资、7×24 小时全自动发货，安心赚取差价！**

---

## 🚀 3 步极速对接指南 (仅需 3 分钟)

### 第一步：获取你的 MaplePass API 密钥
1. 访问 MaplePass 官网 [https://maple1189ai.com/api-cooperation](https://maple1189ai.com/api-cooperation)
2. 登录账号后，在 API 控制台生成你的专属 API Key（格式为 `mp_live_...`）。
3. 确保你的商城个人钱包中有少量 USDT 余额用于采购扣款（支持随时退回）。

---

### 第二步：上传文件并修改配置
1. 打开**宝塔面板** ➔ 进入你的独角数卡站点根目录。
2. 进入独角数卡的 `public/` 目录（例如 `/www/wwwroot/你的网站/public/`）。
3. 上传本插件的 `maplepass_hook.php` 文件到该目录下。
4. 在线编辑 `maplepass_hook.php`，修改文件顶部的两项参数：
   ```php
   // 1. 填入你的真实 API 密钥
   $mapleApiKey = 'mp_live_xxxxxxxxxxxxxxxxxxxxxx';

   // 2. 自定义一段安全通信 Token（任意英文+数字，如 maple_secure_9988）
   $hookSecurityToken = 'maple_secure_9988';
   ```
5. 保存文件。此时浏览器访问 `https://你的发卡网域名/maplepass_hook.php`，若返回 `{"code":403,"msg":"Forbidden..."}` 即表示脚本部署成功！

---

### 第三步：在独角数卡后台添加商品
1. 登录你的独角数卡管理后台。
2. 点击 **【商品管理】** ➔ **【新建商品】**：
   - **商品名称**：例如 `ChatGPT Plus · 谷歌官方通道 (免密秒充)`
   - **发货类型**：选择 **人工发货**（或任意类型均可）
   - **回调地址 (API Hook)** 填入以下链接（注意替换为你的真实域名、Token和商品代码）：
     ```text
     https://你的发卡网域名/maplepass_hook.php?token=maple_secure_9988&product=gptplus_google
     ```
   - **保存商品**即可！

---

## 📦 支持的商品代码 (product 参数对照表)

| product 代码 | 商品名称 | 批发参考底价 | 推荐零售价 | 说明 |
| :--- | :--- | :--- | :--- | :--- |
| `gptplus_google` | ChatGPT Plus 谷歌官方免密秒充 | **15.50 USDT** | 18 ~ 22 USDT | **最畅销爆款**，免密秒充，质保稳定 |
| `gptplus` | ChatGPT Plus 菲律宾专卡直充 | **15.90 USDT** | 16 ~ 20 USDT | 官方正规信用卡直充，支持老号升级 |
| `chatgpt_pro20_ph` | ChatGPT PRO200 旗舰满血版 | **155.00 USDT** | 180 ~ 200 USDT | 顶配无限算力，全版本通用，高客单首选 |
| `chatgpt_go_india` | ChatGPT Go 全球特惠版 | **4.20 USDT** | 6.5 ~ 8 USDT | 限时超低价入门款 |
| `gptplus_ios` | ChatGPT Plus 苹果官方通道 | 20.86 USDT | 24 ~ 28 USDT | 苹果 IAP 独立质保 |

---

## 🛠️ 常见问题排查与技术支持

1. **出卡失败或没收到卡密？**
   - 检查 `public/maplepass_hook.log` 日志文件，所有接口请求、网络错误、余额不足均有详细记录。
   - 常见原因：MaplePass 钱包余额不足，登录 [https://maple1189ai.com](https://maple1189ai.com) 充值即可。
2. **独角数卡前台买家怎么查单？**
   - 脚本出卡成功后，会自动将卡密写入独角数卡数据库并标记为“已完成”。
   - 买家在你的发卡网点击“查询订单”，输入邮箱或订单号即可立即查看兑换卡密或专属充值链接！
3. **技术支持联系方式**：
   - Telegram 官方商务客服：`@fengye1189`
   - Telegram 交流群：`@MaplePassAICommunity`
