<?php
// Mencegah error reporting tampil di response yang dikirim ke mesin
error_reporting(0);

// 1. Terima data mentah (Raw Text) dari mesin X900
$rawData = file_get_contents("php://input");

// 2. URL Google Apps Script Anda
$gasUrl = "https://script.google.com/macros/s/AKfycbyZK-mfXbHaPq3xuQBqta40Z_1Kx6V2Q2crXujHFmLOsJBlSyHc5Ix28se0Bkvk4sgpcA/exec";

// KUNCI REAL-TIME: Pastikan zona waktu PHP sama dengan mesin absensi (WIB)
date_default_timezone_set('Asia/Jakarta');

$hariIni = date("Y-m-d");
$kemarin = date("Y-m-d", strtotime("-1 days"));
$records = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($rawData)) {
    // 3. Parsing data mentah dari mesin menjadi Array
    $lines = explode("\n", trim($rawData));
    
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line)) continue;
        
        $parts = preg_split('/\s+/', $line);
        
        if (count($parts) >= 3 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[1])) {
            $pin = $parts[0];
            $date = $parts[1]; 
            $time = $parts[2];
            $statusCode = isset($parts[3]) ? $parts[3] : '0';
            
            // Filter Tanggal
            if ($date !== $hariIni && $date !== $kemarin) continue; 
            
            $tipe = 'IN'; 
            if ($statusCode === '1' || $statusCode === '5') {
                $tipe = 'OUT';
            } elseif ($statusCode === '0' || $statusCode === '4') {
                $tipe = 'IN';
            }
            
            $records[] = [
                'fingerprintId' => $pin,
                'tanggal' => $date,
                'jam' => $time,
                'tipe' => $tipe
            ];
        }
    }
}

// ==============================================================================
// 4. BALAS MESIN ABSENSI INSTAN (TANPA MENUNGGU GOOGLE SELESAI)
// ==============================================================================
// Kita putuskan koneksi ke mesin dengan cepat sambil bilang "OK"
ob_end_clean();
header("Connection: close\r\n");
header("Content-Encoding: none\r\n");
ignore_user_abort(true); // Biarkan script PHP jalan terus walau mesin sudah putus
ob_start();

echo "OK"; // Teks yang ditunggu oleh mesin

$size = ob_get_length();
header("Content-Length: $size");
ob_end_flush();     // Tembakkan output "OK" ke mesin sekarang juga
flush();            // Paksa server membuang buffer ke mesin
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}


// ==============================================================================
// 5. KERJAKAN PENGIRIMAN KE GOOGLE DI BELAKANG LAYAR (BACKGROUND PROCESS)
// ==============================================================================
if (!empty($records)) {
    $payload = json_encode([
        "func" => "syncFingerprintData",
        "args" => [$records]
    ]);
    
    $ch = curl_init($gasUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); 
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/json',
        'Content-Length: ' . strlen($payload)
    ));
    
    // PHP akan mengeksekusi ini sambil membiarkan mesin sidik jari kembali standby
    $response = curl_exec($ch);
    curl_close($ch);
}
?>
