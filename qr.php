<?php
/**
 * Script PHP simplificado para debug - Gerar QR Code e Verificar Conexão
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(0); // Remove limite de tempo

// Configurações
$apiKey = 'API_KEY';
$device = 'NUMERO DE TELEFONE';
$baseUrl = 'A URL BASE';

echo "=== INICIANDO SCRIPT ===\n";
echo "Hora: " . date('Y-m-d H:i:s') . "\n";
echo "API Key: " . substr($apiKey, 0, 15) . "...\n";
echo "Device: $device\n\n";

/**
 * Função simples para fazer requisições
 */
function simpleRequest($url, $data = null, $method = 'GET') {
    echo "DEBUG: Fazendo requisição $method para: $url\n";
    
    if ($data) {
        echo "DEBUG: Dados enviados: " . json_encode($data) . "\n";
    }
    
    $ch = curl_init();
    
    // Configurações básicas do cURL
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_USERAGENT => 'WhatsApp-QR-Script/1.0'
    ]);
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
    } elseif ($method === 'GET' && $data) {
        $queryString = http_build_query($data);
        $url .= '?' . $queryString;
        curl_setopt($ch, CURLOPT_URL, $url);
        echo "DEBUG: URL completa: $url\n";
    }
    
    echo "DEBUG: Executando requisição...\n";
    $response = curl_exec($ch);
    
    if ($response === false) {
        $error = curl_error($ch);
        echo "ERRO cURL: $error\n";
        curl_close($ch);
        return false;
    }
    
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $info = curl_getinfo($ch);
    
    curl_close($ch);
    
    echo "DEBUG: HTTP Code: $httpCode\n";
    echo "DEBUG: Tempo total: " . $info['total_time'] . "s\n";
    echo "DEBUG: Resposta (primeiros 200 chars): " . substr($response, 0, 200) . "\n\n";
    
    if ($httpCode !== 200) {
        echo "ERRO: HTTP $httpCode\n";
        return false;
    }
    
    $decoded = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo "ERRO: JSON inválido - " . json_last_error_msg() . "\n";
        echo "Resposta bruta: $response\n";
        return false;
    }
    
    return $decoded;
}

// 1. Teste de conectividade básica
echo "1. TESTANDO CONECTIVIDADE...\n";
$testUrl = $baseUrl . '/generate-qr';
echo "Testando acesso a: $testUrl\n";

$context = stream_context_create([
    'http' => [
        'timeout' => 10,
        'ignore_errors' => true
    ]
]);

$headers = @get_headers($testUrl, 1, $context);
if ($headers) {
    echo "OK: Servidor responde\n";
    echo "Status: " . $headers[0] . "\n\n";
} else {
    echo "ERRO: Não foi possível conectar ao servidor\n";
    exit(1);
}

// 2. Verificar status atual
echo "2. VERIFICANDO STATUS ATUAL...\n";
$statusData = [
    'api_key' => $apiKey,
    'device' => $device
];

$statusResponse = simpleRequest($baseUrl . '/status-device', $statusData, 'POST');

if ($statusResponse === false) {
    echo "ERRO: Falha ao verificar status\n";
} else {
    echo "Resposta do status: " . json_encode($statusResponse, JSON_PRETTY_PRINT) . "\n\n";
    
    if (isset($statusResponse['deviceStatus']) && $statusResponse['deviceStatus'] === 'Connected') {
        echo "DISPOSITIVO JÁ CONECTADO!\n";
        exit(0);
    }
}

// 3. Gerar QR Code
echo "3. GERANDO QR CODE...\n";
$qrData = [
    'api_key' => $apiKey,
    'device' => $device,
    'force' => true
];

$qrResponse = simpleRequest($baseUrl . '/generate-qr', $qrData, 'GET');

if ($qrResponse === false) {
    echo "ERRO: Falha ao gerar QR Code\n";
    exit(1);
}

echo "Resposta do QR: " . json_encode($qrResponse, JSON_PRETTY_PRINT) . "\n\n";

if (isset($qrResponse['qrcode'])) {
    echo "QR CODE GERADO COM SUCESSO!\n";
    
    // Salvar QR como arquivo
    $qrBase64 = $qrResponse['qrcode'];
    $qrBase64 = preg_replace('/^data:image\/[a-z]+;base64,/', '', $qrBase64);
    $qrData = base64_decode($qrBase64);
    
    if ($qrData) {
        $filename = "qr_" . $device . "_" . time() . ".png";
        if (file_put_contents($filename, $qrData)) {
            echo "QR salvo como: $filename\n";
            echo "Tamanho do arquivo: " . filesize($filename) . " bytes\n\n";
        }
    }
    
    echo "ESCANEIE O QR CODE AGORA!\n";
    echo "Aguardando conexão";
    
} elseif (isset($qrResponse['msg']) && $qrResponse['msg'] === 'Device already connected!') {
    echo "DISPOSITIVO JÁ CONECTADO!\n";
    exit(0);
} else {
    echo "ERRO: QR Code não encontrado na resposta\n";
    exit(1);
}

// 4. Monitorar conexão
$maxChecks = 24; // 2 minutos (24 x 5s)
$checkCount = 0;

while ($checkCount < $maxChecks) {
    echo ".";
    flush();
    
    sleep(5);
    $checkCount++;
    
    if ($checkCount % 6 == 0) {
        echo " (" . ($checkCount * 5) . "s)\n";
        echo "Verificando status";
    }
    
    $currentStatus = simpleRequest($baseUrl . '/status-device', $statusData, 'POST');
    
    if ($currentStatus && isset($currentStatus['deviceStatus'])) {
        if ($currentStatus['deviceStatus'] === 'Connected') {
            echo "\n\nSUCESSO! DISPOSITIVO CONECTADO!\n";
            echo "Status: " . $currentStatus['deviceStatus'] . "\n";
            echo "Tempo total: " . ($checkCount * 5) . " segundos\n";
            
            // Remove QR code
            if (isset($filename) && file_exists($filename)) {
                unlink($filename);
                echo "QR code removido.\n";
            }
            
            exit(0);
        } else {
            if ($checkCount % 6 == 0) {
                echo "\nStatus atual: " . $currentStatus['deviceStatus'] . "\n";
                echo "Continuando monitoramento";
            }
        }
    }
}

echo "\n\nTIMEOUT! Dispositivo não conectou em " . ($maxChecks * 5) . " segundos.\n";
echo "Tente executar o script novamente.\n";
?>
