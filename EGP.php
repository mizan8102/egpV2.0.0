<?php

// Configuration
$email = "mahmudaconstruction2023@gmail.com";
$password = "egp12345";

// Process multiple Tender IDs if needed
$tenderIds = ["1149580"];

$home_url = "https://www.eprocure.gov.bd/";
$login_url = "https://www.eprocure.gov.bd/LoginSrBean?action=checkLogin";
$cookie_file = __DIR__ . "/cookies.txt";
$base_extract_folder = __DIR__ . "/egp_resource";

// Define Common Headers
$common_headers = [
    "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36",
    "Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8,application/signed-exchange;v=b3;q=0.7",
    "Accept-Language: en-GB,en-US;q=0.9,en;q=0.8",
    "Connection: keep-alive"
];

$ch = curl_init();
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie_file);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie_file);
curl_setopt($ch, CURLOPT_HTTPHEADER, $common_headers);
curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);

// 1. Visit Home Page to get initial cookies
echo "Establishing session...\n";
curl_setopt($ch, CURLOPT_URL, $home_url);
curl_exec($ch);

// 2. Perform Login
$login_data = [
    'emailId' => $email,
    'password' => $password,
    'Login' => 'Login'
];

echo "Logging in as $email...\n";
curl_setopt($ch, CURLOPT_URL, $login_url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($login_data));
curl_setopt($ch, CURLOPT_REFERER, $home_url);

$login_response = curl_exec($ch);

if (curl_errno($ch)) {
    die("Login Error: " . curl_error($ch));
}

$info = curl_getinfo($ch);
if ($info['http_code'] != 200) {
    die("Login failed with HTTP Code: " . $info['http_code']);
}
echo "Login successful.\n\n";

// 3. Loop through Tender IDs
foreach ($tenderIds as $tenderId) {
    echo "========= Processing Tender: $tenderId =========\n";

    $download_url = "https://www.eprocure.gov.bd/TenderSecUploadServlet?tenderId=$tenderId&folderArchId=1&lotNo=Package&funName=zipdownload";

    echo "Downloading archive...\n";
    curl_setopt($ch, CURLOPT_URL, $download_url);
    curl_setopt($ch, CURLOPT_POST, false);
    curl_setopt($ch, CURLOPT_REFERER, "https://www.eprocure.gov.bd/tenderer/TenderDocView.jsp?tenderId=$tenderId");

    $download_response = curl_exec($ch);

    if (curl_errno($ch)) {
        echo "Download Error for $tenderId: " . curl_error($ch) . "\n";
        continue;
    }

    $info = curl_getinfo($ch);
    $http_code = $info['http_code'];
    $content_type = $info['content_type'];

    if ($http_code == 200 && (strpos($content_type, 'zip') !== false || strlen($download_response) > 5000)) {
        $zip_filename = __DIR__ . "/tender_{$tenderId}.zip";
        file_put_contents($zip_filename, $download_response);
        echo "Saved: " . basename($zip_filename) . " (" . strlen($download_response) . " bytes)\n";

        // 4. Extract Zip to specific tender subfolder
        $tender_folder = $base_extract_folder . "/" . $tenderId;
        if (!is_dir($tender_folder)) {
            mkdir($tender_folder, 0777, true);
        }

        $zip = new ZipArchive;
        if ($zip->open($zip_filename) === TRUE) {
            $zip->extractTo($tender_folder);
            $zip->close();
            echo "Extracted to: egp_resource/$tenderId\n";
            unlink($zip_filename); // Delete zip
            echo "Cleaned up zip file.\n";
        } else {
            echo "Failed to open zip file.\n";
            continue;
        }

        // 5. Extract PDF Text
        $pdf_file = $tender_folder . "/Section2_Tender Data Sheet/Section2_Tender Data Sheet.pdf";
        if (file_exists($pdf_file)) {
            echo "Parsing PDF: Section2_Tender Data Sheet.pdf\n";

            require_once __DIR__ . '/vendor/autoload.php';

            try {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($pdf_file);
                $text = $pdf->getText();

                echo "--------------------------------------------------\n";
                echo "PDF CONTENT (Section-Wise Split):\n";

                $sections = preg_split('/(?=\n[A-Z]\.\s|TDS\s\d+\.)/', $text);

                foreach ($sections as $idx => $section) {
                    $section = trim($section);
                    if (empty($section)) continue;
                    echo "SECTION " . ($idx + 1) . ":\n$section\n";
                    echo "--------------------------------------------------\n";
                }
            } catch (\Exception $e) {
                echo "Error parsing PDF: " . $e->getMessage() . "\n";
            }
        } else {
            echo "Target PDF not found in extracted files.\n";
        }
    } else {
        echo "Failed to download $tenderId. Code: $http_code, Type: $content_type\n";
    }
    echo "\n";
}

curl_close($ch);
echo "All tasks completed.\n";
