<?php
/**
 * MaplePass x 独角数卡 (Dujiaoka) 自动化出卡与自动发货中间件
 * 
 * 官方网站: https://maple1189ai.com
 * 文档与支持: https://maple1189ai.com/guide/faka-api-integration
 * 适用环境: 独角数卡 (Dujiaoka) 2.x 全版本，PHP 7.4 / 8.0 / 8.1 / 8.2 / 8.3
 * 
 * 【安装说明】:
 * 1. 将本文件上传到独角数卡的 public/ 目录下（即通过浏览器可访问: https://你的发卡网域名/maplepass_hook.php）
 * 2. 修改下方配置项 中的 $mapleApiKey 为你在 MaplePass 申请的 API Key
 * 3. 在独角数卡后台新建商品，设置发货方式为“人工发货”，在【回调地址 (API Hook)】中填入：
 *    https://你的发卡网域名/maplepass_hook.php?token=自定义密钥&product=商品代码
 * 4. 买家付款后，独角数卡将全自动回调本文件，本文件自动向 MaplePass 采购并写回独角数卡订单卡密！
 */

// ==============================================================================
// 1. 核心参数配置（请根据实际情况修改）
// ==============================================================================

// 你的 MaplePass 官方批发 API 密钥 (在 https://maple1189ai.com/api-cooperation 页面获取)
$mapleApiKey = 'mp_live_your_api_key_here';

// 安全通信 Token (防止非独角数卡的恶意伪造请求，请修改为一段任意随机字符串)
// 填入独角数卡后台商品 API Hook URL 时，需带上 ?token=此处的字符串
$hookSecurityToken = 'maple_pass_secure_token_8899';

// MaplePass 批发下单端点 (通常无需修改)
$mapleApiEndpoint = 'https://maple1189ai.com/api/v1/wholesale/orders';

// 日志文件路径 (便于宝塔文件管理中查看与排查)
$logFilePath = __DIR__ . '/maplepass_hook.log';

// ==============================================================================
// 2. 辅助日志函数
// ==============================================================================
function writeHookLog($message, $data = null) {
    global $logFilePath;
    $time = date('Y-m-d H:i:s');
    $log = "[{$time}] {$message}";
    if ($data !== null) {
        $log .= " | DATA: " . (is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE));
    }
    $log .= PHP_EOL;
    @file_put_contents($logFilePath, $log, FILE_APPEND);
}

// 跨域与 JSON 头
header('Content-Type: application/json; charset=utf-8');

// ==============================================================================
// 3. 安全与入参校验
// ==============================================================================

// 校验 Token
$providedToken = $_GET['token'] ?? '';
if (empty($providedToken) || $providedToken !== $hookSecurityToken) {
    http_response_code(403);
    writeHookLog("【权限拒绝】无效的安全 Token: {$providedToken}");
    echo json_encode(['code' => 403, 'msg' => 'Forbidden: Invalid Hook Token']);
    exit;
}

// 接收独角数卡 ApiHook POST 的 JSON 数据
$rawBody = file_get_contents('php://input');
if (empty($rawBody)) {
    http_response_code(400);
    writeHookLog("【请求错误】收到的请求体为空");
    echo json_encode(['code' => 400, 'msg' => 'Bad Request: Empty Body']);
    exit;
}

$payload = json_decode($rawBody, true);
if (!is_array($payload) || empty($payload['order_sn'])) {
    http_response_code(400);
    writeHookLog("【请求错误】无法解析独角数卡订单数据", $rawBody);
    echo json_encode(['code' => 400, 'msg' => 'Bad Request: Missing order_sn']);
    exit;
}

$orderSn = trim($payload['order_sn']);
$quantity = isset($payload['buy_amount']) ? intval($payload['buy_amount']) : 1;
if ($quantity <= 0) $quantity = 1;

// 获取商品代号：优先从 URL 参数 product 获取，其次从 payload 获取
$productKey = $_GET['product'] ?? ($payload['product'] ?? 'gptplus_google');

writeHookLog("【收到回调】订单号: {$orderSn}, 商品: {$productKey}, 数量: {$quantity}");

// ==============================================================================
// 4. 调用 MaplePass 官方批发 API 下单 (HMAC-SHA256 签名)
// ==============================================================================

if ($mapleApiKey === 'mp_live_your_api_key_here' || empty($mapleApiKey)) {
    http_response_code(500);
    writeHookLog("【配置错误】请先在 maplepass_hook.php 中配置您的真实 MAPLE_API_KEY");
    echo json_encode(['code' => 500, 'msg' => 'Configuration Error: MAPLE_API_KEY not configured']);
    exit;
}

$timestamp = strval(time());
$idempotencyKey = 'faka_' . substr(preg_replace('/[^A-Za-z0-9_-]/', '', $orderSn), 0, 60);

$recipient = '';
if (!empty($payload['recipient'])) {
    $recipient = trim($payload['recipient']);
} elseif (!empty($payload['other_ipu'])) {
    if (is_array($payload['other_ipu'])) {
        $recipient = trim(reset($payload['other_ipu']) ?: '');
    } else {
        $decoded = json_decode($payload['other_ipu'], true);
        if (is_array($decoded)) {
            $recipient = trim(reset($decoded) ?: '');
        } else {
            $recipient = trim($payload['other_ipu']);
        }
    }
} elseif (!empty($payload['info'])) {
    $recipient = trim($payload['info']);
}

$orderData = [
    'product'         => $productKey,
    'quantity'        => $quantity,
    'idempotency_key' => $idempotencyKey,
];
if (!empty($recipient)) {
    $orderData['recipient'] = $recipient;
}
$orderJson = json_encode($orderData, JSON_UNESCAPED_SLASHES);

// 解析 Path 用于签名
$urlParts = parse_url($mapleApiEndpoint);
$path = $urlParts['path'] ?? '/api/v1/wholesale/orders';

// 计算 Canonical Signature
$bodyHash = hash('sha256', $orderJson);
$canonicalString = "{$timestamp}\nPOST\n{$path}\n{$bodyHash}";
$signature = hash_hmac('sha256', $canonicalString, $mapleApiKey);

// 发起 cURL 请求
$ch = curl_init($mapleApiEndpoint);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $orderJson,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 45,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $mapleApiKey,
        'x-maple-timestamp: ' . $timestamp,
        'x-maple-signature: ' . $signature,
    ],
]);

$apiResponse = curl_exec($ch);
$httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($curlError) {
    http_response_code(502);
    writeHookLog("【网络超时】cURL 请求异常: {$curlError}");
    echo json_encode(['code' => 502, 'msg' => 'Gateway Timeout: ' . $curlError]);
    exit;
}

$result = json_decode($apiResponse, true);

if ($httpStatus !== 200 && $httpStatus !== 201) {
    $errorMsg = $result['message'] ?? ($result['error'] ?? 'API response HTTP ' . $httpStatus);
    writeHookLog("【出卡失败】订单: {$orderSn}, 错误: {$errorMsg}", $apiResponse);
    http_response_code($httpStatus >= 400 && $httpStatus < 600 ? $httpStatus : 500);
    echo json_encode(['code' => $httpStatus, 'msg' => 'Procurement Failed: ' . $errorMsg, 'raw' => $result]);
    exit;
}

writeHookLog("【采购成功】订单: {$orderSn}, 返回状态: " . ($result['status'] ?? 'OK'));

// ==============================================================================
// 5. 格式化交付卡密内容
// ==============================================================================
$deliveryLines = [];

if (!empty($result['deliveries']) && is_array($result['deliveries'])) {
    $count = count($result['deliveries']);
    foreach ($result['deliveries'] as $idx => $item) {
        $prefix = $count > 1 ? ("【第 " . ($idx + 1) . " 份】\n") : "";
        $content = trim($item['content'] ?? '');
        $cdk = trim($item['cdk'] ?? '');
        $redemptionUrl = trim($item['redemption_url'] ?? '');

        if (!empty($content)) {
            $deliveryLines[] = $prefix . $content;
        } elseif (!empty($cdk)) {
            $block = "卡密/兑换码：{$cdk}";
            if (!empty($redemptionUrl)) {
                $block .= "\n官方兑换地址：{$redemptionUrl}";
            }
            $deliveryLines[] = $prefix . $block;
        }
    }
}

if (empty($deliveryLines)) {
    $deliveryLines[] = "已完成自动化交付。MaplePass 流水号: " . ($result['order_number'] ?? $orderSn);
}

$finalCardInfo = implode("\n------------------------------------\n", $deliveryLines);

// ==============================================================================
// 6. 自动更新独角数卡本地数据库 (更新 info 字段并将 status 置为 4[已完成])
// ==============================================================================

$dbUpdated = false;
$envPath = dirname(__DIR__) . '/.env';

if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $envConfig = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if (strpos($line, '#') === 0 || strpos($line, '=') === false) continue;
        list($k, $v) = explode('=', $line, 2);
        $envConfig[trim($k)] = trim(trim($v), '"\'');
    }

    $dbHost = $envConfig['DB_HOST'] ?? '127.0.0.1';
    $dbPort = $envConfig['DB_PORT'] ?? '3306';
    $dbName = $envConfig['DB_DATABASE'] ?? 'dujiaoka';
    $dbUser = $envConfig['DB_USERNAME'] ?? 'root';
    $dbPass = $envConfig['DB_PASSWORD'] ?? '';

    try {
        $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        // 独角数卡状态: 4 代表 STATUS_COMPLETED (已完成)
        // info 字段即为买家在网页查单时展示的卡密/发货内容
        $stmt = $pdo->prepare("UPDATE orders SET info = :info, status = 4, updated_at = NOW() WHERE order_sn = :order_sn");
        $stmt->execute([
            ':info'     => $finalCardInfo,
            ':order_sn' => $orderSn,
        ]);

        $dbUpdated = true;
        writeHookLog("【数据库更新成功】已将卡密写入独角数卡订单: {$orderSn}");
    } catch (Exception $e) {
        writeHookLog("【数据库更新异常】" . $e->getMessage());
    }
} else {
    writeHookLog("【提示】未找到上级目录 .env 文件，跳过本地数据库更新");
}

// 成功响应独角数卡
echo json_encode([
    'code'       => 200,
    'msg'        => 'success',
    'order_sn'   => $orderSn,
    'db_updated' => $dbUpdated,
    'deliveries' => count($deliveryLines),
]);
