<?php
/**
 * API para receber e hospedar imagens e vídeos
 * Endpoint: POST /api-receiver.php
 * Header: X-Signature: adm1nfx2025.123@#$
 * Body: FormData com campo 'image'
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Signature');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Validar método HTTP
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método não permitido. Use POST.']);
    exit;
}

// Validar autenticação
$requiredSignature = 'adm1nfx2025.123@#$';
$providedSignature = $_SERVER['HTTP_X_SIGNATURE'] ?? '';

if ($providedSignature !== $requiredSignature) {
    http_response_code(401);
    echo json_encode(['error' => 'Autenticação inválida']);
    exit;
}

// Verificar se foi enviado um arquivo
if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Nenhum arquivo enviado ou erro no upload']);
    exit;
}

$file = $_FILES['image'];

// Validar tipo de arquivo
$allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/jpg'];
$allowedVideoTypes = ['video/mp4', 'video/webm', 'video/quicktime', 'video/x-msvideo'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$isVideo = in_array($mimeType, $allowedVideoTypes);
$isImage = in_array($mimeType, $allowedImageTypes);

if (!$isImage && !$isVideo) {
    http_response_code(400);
    echo json_encode(['error' => 'Tipo de arquivo não permitido. Use imagens (JPEG, PNG, GIF, WEBP) ou vídeos (MP4, WEBM, MOV)']);
    exit;
}

// Validar tamanho do arquivo
$maxFileSize = $isVideo ? 50 * 1024 * 1024 : 2 * 1024 * 1024;
if ($file['size'] > $maxFileSize) {
    http_response_code(400);
    echo json_encode(['error' => $isVideo ? 'Vídeo muito grande. Máximo: 50MB' : 'Imagem muito grande. Máximo: 2MB']);
    exit;
}

// Criar diretório se não existir
$uploadDir = __DIR__ . ($isVideo ? '/videos/' : '/images/');
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$randomHash = bin2hex(random_bytes(16));
$timestamp = time();
$originalSize = $file['size'];

// ==========================================
// VÍDEO: salva direto sem conversão
// ==========================================
if ($isVideo) {
    $videoExtensions = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/x-msvideo' => 'avi'];
    $ext = $videoExtensions[$mimeType] ?? 'mp4';
    $filename = $randomHash . '_' . $timestamp . '.' . $ext;
    $filepath = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        http_response_code(500);
        echo json_encode(['error' => 'Erro ao salvar vídeo']);
        exit;
    }

    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'];
    $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
    $baseUrl = $protocol . '://' . $host . ($scriptDir === '/' ? '' : $scriptDir);
    $fileUrl = $baseUrl . '/videos/' . $filename;

    http_response_code(200);
    echo json_encode([
        'success' => true,
        'url' => $fileUrl,
        'filename' => $filename,
        'originalSize' => $originalSize,
        'originalMimeType' => $mimeType,
        'type' => 'video'
    ]);
    exit;
}

// ==========================================
// IMAGEM: converte para WebP
// ==========================================
$filename = $randomHash . '_' . $timestamp . '.webp';
$filepath = $uploadDir . $filename;

try {
    $sourceImage = null;

    switch ($mimeType) {
        case 'image/jpeg':
        case 'image/jpg':
            $sourceImage = @imagecreatefromjpeg($file['tmp_name']);
            break;
        case 'image/png':
            $sourceImage = @imagecreatefrompng($file['tmp_name']);
            break;
        case 'image/gif':
            $sourceImage = @imagecreatefromgif($file['tmp_name']);
            break;
        case 'image/webp':
            $sourceImage = @imagecreatefromwebp($file['tmp_name']);
            break;
        default:
            throw new Exception('Tipo de imagem não suportado para conversão');
    }

    if ($sourceImage === false) {
        throw new Exception('Não foi possível processar a imagem');
    }

    if ($mimeType === 'image/png' || $mimeType === 'image/gif') {
        imagealphablending($sourceImage, false);
        imagesavealpha($sourceImage, true);
    }

    $originalWidth = imagesx($sourceImage);
    $originalHeight = imagesy($sourceImage);
    $maxWidth = 2048;
    $maxHeight = 2048;
    $newWidth = $originalWidth;
    $newHeight = $originalHeight;

    if ($originalWidth > $maxWidth || $originalHeight > $maxHeight) {
        $ratio = min($maxWidth / $originalWidth, $maxHeight / $originalHeight);
        $newWidth = round($originalWidth * $ratio);
        $newHeight = round($originalHeight * $ratio);
    }

    $optimizedImage = imagecreatetruecolor($newWidth, $newHeight);
    imagealphablending($optimizedImage, false);
    imagesavealpha($optimizedImage, true);
    $transparent = imagecolorallocatealpha($optimizedImage, 0, 0, 0, 127);
    imagefill($optimizedImage, 0, 0, $transparent);
    imagealphablending($optimizedImage, true);

    imagecopyresampled($optimizedImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $originalWidth, $originalHeight);

    if (!imagewebp($optimizedImage, $filepath, 85)) {
        throw new Exception('Erro ao salvar imagem WebP');
    }

    imagedestroy($sourceImage);
    imagedestroy($optimizedImage);

    $optimizedSize = filesize($filepath);
    $compressionRatio = round((1 - ($optimizedSize / $originalSize)) * 100, 1);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Erro ao processar imagem: ' . $e->getMessage()]);
    exit;
}

$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$scriptDir = dirname($_SERVER['SCRIPT_NAME']);
$baseUrl = $protocol . '://' . $host . ($scriptDir === '/' ? '' : $scriptDir);
$imageUrl = $baseUrl . '/images/' . $filename;

http_response_code(200);
echo json_encode([
    'success' => true,
    'url' => $imageUrl,
    'filename' => $filename,
    'originalSize' => $originalSize,
    'optimizedSize' => $optimizedSize,
    'compressionRatio' => $compressionRatio . '%',
    'dimensions' => [
        'width' => $newWidth,
        'height' => $newHeight
    ],
    'originalMimeType' => $mimeType,
    'outputFormat' => 'image/webp'
]);
