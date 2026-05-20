<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Signature');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método não permitido. Use POST.']);
    exit;
}

if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Nenhum arquivo enviado']);
    exit;
}

$apiKey = "pJKvwv1g76";
$image = base64_encode(file_get_contents($_FILES['image']['tmp_name']));

$url = "https://api.imgbb.com/1/upload?key=" . $apiKey;
$data = ['image' => $image];

$options = [
    'http' => [
        'header'  => "Content-type: application/x-www-form-urlencoded",
        'method'  => 'POST',
        'content' => http_build_query($data)
    ]
];

$context = stream_context_create($options);
$result = file_get_contents($url, false, $context);
$json = json_decode($result, true);

if ($json && $json['success']) {
    echo json_encode([
        'success' => true,
        'url' => $json['data']['url']
    ]);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Erro ao enviar para ImgBB']);
}
?>
