# Maple 官方一手兑换站 · API 对接技术规范文档

> **官方兑换站域名**: `https://maple11.app`  
> **接口基准地址**: `https://maple11.app`  
> **服务属性**: 官方一手货源交付 · 7×24 小时全自动秒级代充 · 100% 独立白标  
> **适用对象**: 自建商城、发卡网系统、合作兑换平台、Telegram 机器人

---

## 一、业务模式与核心优势

Maple 官方兑换站专为合作商户、发卡网站长及分销平台提供高效、稳定的 ChatGPT Plus 自动化代充与卡密核销接口：

1. **100% 独立白标**: `https://maple11.app` 界面纯净中立，绝无任何商城购买入口与标价，严密保护贵方的私域客户资产。
2. **多凭据秒级自动代充**: 买家仅需提供官方支付链接（`https://pay.openai.com/c/cs_live_...`）、Session JSON 或纯 Account ID，系统 5~15 秒全自动代充到账。
3. **高并发毫秒级验卡**: 提供标准验真接口，买家输入卡密后毫秒级返回卡密可用状态与套餐规格，杜绝无效提交。
4. **全自动高可用集群**: 一手官方通道直连，具备高并发排队与自动重试容灾，保障全天候履约不卡单。

---

## 二、核心 API 接口定义

---

### 接口 1：卡密有效性与套餐验真 (`verify-cardkey`)

在买家输入卡密后，您的系统可先调用此接口查验卡密是否有效、是否已被核销以及套餐类型。

- **接口地址**: `POST https://maple11.app/api/v1/verify-cardkey`
- **请求方法**: `POST`
- **Content-Type**: `application/json`

#### 请求参数
| 字段名 | 类型 | 必填 | 说明 |
| :--- | :--- | :---: | :--- |
| `cardKey` | string | 是 | 待验证的卡密代码 |

#### 请求体示例
```json
{
  "cardKey": "MP-PLUS-A7K3M9X2B6"
}
```

#### 成功响应 (HTTP 200)
```json
{
  "code": 0,
  "message": "success",
  "data": {
    "valid": true,
    "status": 0,
    "statusDesc": "未核销",
    "productId": "plus",
    "productName": "ChatGPT Plus (官方一手免密秒充)"
  }
}
```

#### 字段说明
- `code`: `0` 表示业务正常，非 `0` 表示异常
- `data.valid`: `true` 表示卡密格式与有效性通过
- `data.status`: `0` 为**未核销（可正常使用）**；`1` 或 `2` 为已使用/已失效
- `data.productName`: 对应套餐规格全称

---

### 接口 2：提交卡密与全自动代充 (`redeem`)

买家在贵方站点输入 ChatGPT 付款链接（或 Session）后，贵方后台调用本接口开始全自动代充。系统在 5~15 秒内完成官方充值。

- **接口地址**: `POST https://maple11.app/api/v1/redeem`
- **请求方法**: `POST`
- **Content-Type**: `application/json`

#### 请求参数
| 字段名 | 类型 | 必填 | 说明 |
| :--- | :--- | :---: | :--- |
| `cardKey` | string | 是 | 购买的卡密代码 |
| `accountSession` | string | 是 | 买家的 ChatGPT 付款链接（`https://pay.openai.com/...`）、Session JSON 或纯 Account ID |

#### 请求体示例
```json
{
  "cardKey": "MP-PLUS-A7K3M9X2B6",
  "accountSession": "https://pay.openai.com/c/cs_live_a1b2c3d4e5f6g7h8..."
}
```

#### 成功响应 (HTTP 200)
```json
{
  "code": 0,
  "message": "充值任务已完成",
  "data": {
    "recordId": "ORD-20261101-0012",
    "status": "DELIVERED",
    "plan": "plus"
  }
}
```

#### 失败响应 (HTTP 200)
```json
{
  "code": 1,
  "message": "该卡密不存在或已被使用"
}
```

---

### 接口 3：库存与系统健康状态 (`inventory-status`)

用于合作方系统监控上游货源可用性与服务健康状态。

- **接口地址**: `GET https://maple11.app/api/v1/inventory-status`
- **请求方法**: `GET`

#### 成功响应 (HTTP 200)
```json
{
  "code": 0,
  "message": "success",
  "data": {
    "available": 99,
    "plusAvailable": 99,
    "maintenance": false
  }
}
```

---

## 三、完整可运行代码示例

### 1. PHP 示例（纯原生 cURL，即插即用）
```php
<?php
$apiBase = 'https://maple11.app';

function redeemChatGPTPlus($cardKey, $paymentUrl) {
    global $apiBase;

    // 1. 验证卡密
    $ch = curl_init("{$apiBase}/api/v1/verify-cardkey");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cardKey' => $cardKey]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10
    ]);
    $verifyRes = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (empty($verifyRes['code']) || $verifyRes['code'] !== 0 || empty($verifyRes['data']['valid'])) {
        throw new Exception("卡密无效或已被使用: " . ($verifyRes['message'] ?? ''));
    }

    // 2. 提交免密代充
    $ch = curl_init("{$apiBase}/api/v1/redeem");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode([
            'cardKey' => $cardKey,
            'accountSession' => $paymentUrl
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60
    ]);
    $redeemRes = json_decode(curl_exec($ch), true);
    curl_close($ch);

    if (empty($redeemRes['code']) || $redeemRes['code'] !== 0) {
        throw new Exception("代充未成功: " . ($redeemRes['message'] ?? ''));
    }

    return $redeemRes;
}

// 调用示例
try {
    $result = redeemChatGPTPlus('MP-PLUS-A7K3M9X2B6', 'https://pay.openai.com/c/cs_live_xxxx');
    echo "充值成功！订单流水号: " . $result['data']['recordId'] . "\n";
} catch (Exception $e) {
    echo "处理失败: " . $e->getMessage() . "\n";
}
?>
```

---

### 2. Python 示例 (`requests`)
```python
import requests

API_BASE = "https://maple11.app"

def redeem_card(card_key: str, checkout_url: str):
    # 1. 验卡
    v_res = requests.post(
        f"{API_BASE}/api/v1/verify-cardkey",
        json={"cardKey": card_key},
        timeout=10
    ).json()

    if v_res.get("code") != 0 or not v_res.get("data", {}).get("valid"):
        raise Exception(f"卡密无效: {v_res.get('message')}")

    # 2. 提交充值
    r_res = requests.post(
        f"{API_BASE}/api/v1/redeem",
        json={"cardKey": card_key, "accountSession": checkout_url},
        timeout=60
    ).json()

    if r_res.get("code") != 0:
        raise Exception(f"充值未成功: {r_res.get('message')}")

    return r_res

# 调用示例
if __name__ == "__main__":
    res = redeem_card("MP-PLUS-A7K3M9X2B6", "https://pay.openai.com/c/cs_live_xxxx")
    print("充值成功:", res)
```

---

## 四、极简免开发方案（URL 自动填卡）

如果贵方不想编写任何代码，可以直接在发卡网商品发货文本中附上带参链接，买家点开即自动带入卡密：

```text
【ChatGPT Plus 极速激活指引】
您的卡密：{CDK}
请点击官方兑换站一键开通：https://maple11.app/?cdk={CDK}
（点击链接卡密将自动填入，直接粘贴您的 ChatGPT 升级链接即可秒级开通）
```
