<?php
session_start();

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Directories
$uploadDir = "logs/";
$zipDir = "compressed/";
$zipFile = $zipDir . "compressed_log.zip";

// Create directories if not exist
if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
if (!is_dir($zipDir)) mkdir($zipDir, 0777, true);

$message = $error = "";

// Handle upload
if (isset($_POST['upload'])) {
    if (!empty($_FILES['logFile']['name'])) {
        $fileName = basename($_FILES['logFile']['name']);
        $filePath = $uploadDir . $fileName;

        if (pathinfo($filePath, PATHINFO_EXTENSION) !== "log") {
            $error = "Only .log files are allowed!";
        } elseif (move_uploaded_file($_FILES['logFile']['tmp_name'], $filePath)) {
            $message = "File uploaded successfully!";
        } else {
            $error = "Error uploading file.";
        }
    } else {
        $error = "Please select a file.";
    }
}

// Handle compression
if (isset($_POST['compress']) && isset($_POST['file'])) {
    $fileToCompress = $_POST['file'];
    $sourceFile = $uploadDir . $fileToCompress;
    $zip = new ZipArchive();

    if (!file_exists($sourceFile)) {
        $error = "Selected file does not exist.";
    } else {
        $originalSize = filesize($sourceFile);
        $entropy = calculateEntropy(file_get_contents($sourceFile));

        $startTime = microtime(true);
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            $zip->addFile($sourceFile, $fileToCompress);
            $zip->close();
            $compressionTime = microtime(true) - $startTime;

            $compressedSize = filesize($zipFile);
            $compressionRatio = $originalSize > 0 ? $compressedSize / $originalSize : 0;

            $decompStart = microtime(true);
            $tmpDir = $zipDir . "temp/";
            mkdir($tmpDir, 0777, true);
            $zip->open($zipFile);
            $zip->extractTo($tmpDir);
            $zip->close();
            $decompressionTime = microtime(true) - $decompStart;
            array_map('unlink', glob($tmpDir . "*"));
            rmdir($tmpDir);

            $message = "✅ Compression completed successfully!<br>";
            $message .= "📄 Original Size: " . formatBytes($originalSize) . "<br>";
            $message .= "📦 Compressed Size: " . formatBytes($compressedSize) . "<br>";
            $message .= "📉 Compression Ratio: " . round($compressionRatio, 4) . "<br>";
            $message .= "🔐 Estimated Entropy: " . round($entropy, 4) . " bits/byte<br>";
            $message .= "⏱ Compression Time: " . round($compressionTime, 4) . " seconds<br>";
            $message .= "⏱ Decompression Time: " . round($decompressionTime, 4) . " seconds<br>";
        } else {
            $error = "Error compressing file.";
        }
    }
}

// Handle download
if (isset($_POST['download']) && file_exists($zipFile)) {
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($zipFile) . '"');
    readfile($zipFile);
    exit();
}

// Handle delete
if (isset($_POST['delete'])) {
    array_map('unlink', glob($uploadDir . "*.log"));
    $message = "🗑️ All log files deleted!";
}

// Helpers
function formatBytes($bytes, $precision = 2) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    return round($bytes / (1 << (10 * $pow)), $precision) . ' ' . $units[$pow];
}

function calculateEntropy($data) {
    $h = 0;
    $length = strlen($data);
    if ($length === 0) return 0;
    $frequency = count_chars($data, 1);
    foreach ($frequency as $f) {
        $p = $f / $length;
        $h -= $p * log($p, 2);
    }
    return $h;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Log Compression</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container mt-5">
    <h3 class="text-center">Log Management Dashboard</h3>
    <p class="text-center">Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>! <a href="logout.php">Logout</a></p>

    <?php if ($message): ?>
        <div class="alert alert-success"><?php echo nl2br($message); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="card p-4 shadow">
        <h5>Upload Log File:</h5>
        <form method="post" enctype="multipart/form-data">
            <input type="file" name="logFile" class="form-control mb-2" required>
            <button type="submit" name="upload" class="btn btn-primary">Upload</button>
        </form>

        <h5 class="mt-4">Available Logs:</h5>
        <form method="post">
            <select name="file" class="form-control mb-2" required>
                <?php
                $logFiles = glob($uploadDir . "*.log");
                if (count($logFiles) > 0) {
                    foreach ($logFiles as $file) {
                        echo "<option value='" . basename($file) . "'>" . basename($file) . "</option>";
                    }
                } else {
                    echo "<option>No log files found</option>";
                }
                ?>
            </select>
            <button type="submit" name="compress" class="btn btn-warning">Compress Selected Log</button>
            <button type="submit" name="download" class="btn btn-success">Download Compressed Log</button>
            <button type="submit" name="delete" class="btn btn-danger">Delete All Logs</button>
        </form>
    </div>
</body>
</html>
