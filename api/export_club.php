<?php
/**
 * API: Export Club Members as XLSX
 * GET /api/export_club.php?club_id=123
 * — ดาวน์โหลดรายชื่อสมาชิกชุมนุม (.xlsx)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

startSession();

$clubId = (int)($_GET['club_id'] ?? 0);
if ($clubId <= 0) {
    http_response_code(400);
    echo 'Missing club_id';
    exit;
}

$pdo = getDB();

// Get club info
$stmt = $pdo->prepare("SELECT id, name, teacher_name, place FROM clubs WHERE id = ?");
$stmt->execute([$clubId]);
$club = $stmt->fetch();

if (!$club) {
    http_response_code(404);
    echo 'Club not found';
    exit;
}

// Get members
$stmt = $pdo->prepare("
    SELECT s.student_id, s.prefix, s.name, s.level, s.room, s.number
    FROM bookings b
    JOIN students s ON b.student_id = s.student_id
    WHERE b.table_id = ?
    ORDER BY s.level, s.room, s.number
");
$stmt->execute([$clubId]);
$members = $stmt->fetchAll();

$clubName = $club['name'];
$safeFileName = preg_replace('/[^a-zA-Z0-9ก-๙\s\-_]/u', '', $clubName);
$safeFileName = trim($safeFileName) ?: 'club_' . $clubId;

// Generate XLSX using Office Open XML (ZIP with XML files)
$tmpFile = tempnam(sys_get_temp_dir(), 'xlsx');

$zip = new ZipArchive();
if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    echo 'Cannot create file';
    exit;
}

// [Content_Types].xml
$zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
    <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
    <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
    <Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
</Types>');

// _rels/.rels
$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

// xl/_rels/workbook.xml.rels
$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
    <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
    <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>');

// xl/workbook.xml
$zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
          xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
    <sheets>
        <sheet name="รายชื่อสมาชิก" sheetId="1" r:id="rId1"/>
    </sheets>
</workbook>');

// xl/styles.xml — header style (bold)
$zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <fonts count="2">
        <font><sz val="11"/><name val="TH SarabunPSK"/></font>
        <font><b/><sz val="12"/><name val="TH SarabunPSK"/></font>
    </fonts>
    <fills count="3">
        <fill><patternFill patternType="none"/></fill>
        <fill><patternFill patternType="gray125"/></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>
    </fills>
    <borders count="2">
        <border/>
        <border>
            <left style="thin"><color auto="1"/></left>
            <right style="thin"><color auto="1"/></right>
            <top style="thin"><color auto="1"/></top>
            <bottom style="thin"><color auto="1"/></bottom>
        </border>
    </borders>
    <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
    <cellXfs count="3">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
        <xf numFmtId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">
            <alignment horizontal="center" vertical="center" wrapText="1"/>
        </xf>
        <xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1" applyAlignment="1">
            <alignment vertical="center"/>
        </xf>
    </cellXfs>
</styleSheet>');

// Build shared strings
$headers = ['ลำดับ', 'เลขประจำตัว', 'คำนำหน้า', 'ชื่อ-สกุล', 'ระดับชั้น', 'ห้อง', 'เลขที่', 'ชุมนุม'];
$strings = $headers; // Start with headers

foreach ($members as $m) {
    $strings[] = $m['student_id'];
    $strings[] = $m['prefix'] ?? '';
    $strings[] = $m['name'];
    $strings[] = $m['level'];
    $strings[] = $m['room'];
    $strings[] = $m['number'];
    $strings[] = $clubName;
}

// Create unique string index
$uniqueStrings = [];
$stringIndex = [];
foreach ($strings as $s) {
    $s = (string)$s;
    if (!isset($stringIndex[$s])) {
        $stringIndex[$s] = count($uniqueStrings);
        $uniqueStrings[] = $s;
    }
}

$ssXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
$ssXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . count($strings) . '" uniqueCount="' . count($uniqueStrings) . '">';
foreach ($uniqueStrings as $s) {
    $ssXml .= '<si><t>' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
}
$ssXml .= '</sst>';
$zip->addFromString('xl/sharedStrings.xml', $ssXml);

// Build sheet data
$colLetters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];

$sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
$sheetXml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
$sheetXml .= '<cols>';
$sheetXml .= '<col min="1" max="1" width="8" customWidth="1"/>';   // ลำดับ
$sheetXml .= '<col min="2" max="2" width="15" customWidth="1"/>';  // เลขประจำตัว
$sheetXml .= '<col min="3" max="3" width="12" customWidth="1"/>';  // คำนำหน้า
$sheetXml .= '<col min="4" max="4" width="25" customWidth="1"/>';  // ชื่อ-สกุล
$sheetXml .= '<col min="5" max="5" width="12" customWidth="1"/>';  // ระดับชั้น
$sheetXml .= '<col min="6" max="6" width="8" customWidth="1"/>';   // ห้อง
$sheetXml .= '<col min="7" max="7" width="8" customWidth="1"/>';   // เลขที่
$sheetXml .= '<col min="8" max="8" width="30" customWidth="1"/>';  // ชุมนุม
$sheetXml .= '</cols>';
$sheetXml .= '<sheetData>';

// Header row (row 1)
$sheetXml .= '<row r="1" ht="20">';
foreach ($headers as $i => $h) {
    $sheetXml .= '<c r="' . $colLetters[$i] . '1" t="s" s="1"><v>' . $stringIndex[$h] . '</v></c>';
}
$sheetXml .= '</row>';

// Data rows
$rowNum = 2;
foreach ($members as $idx => $m) {
    $sheetXml .= '<row r="' . $rowNum . '">';
    
    // ลำดับ (number, not shared string)
    $sheetXml .= '<c r="A' . $rowNum . '" s="2"><v>' . ($idx + 1) . '</v></c>';
    
    // เลขประจำตัว
    $sheetXml .= '<c r="B' . $rowNum . '" t="s" s="2"><v>' . $stringIndex[(string)$m['student_id']] . '</v></c>';
    
    // คำนำหน้า
    $sheetXml .= '<c r="C' . $rowNum . '" t="s" s="2"><v>' . $stringIndex[(string)($m['prefix'] ?? '')] . '</v></c>';
    
    // ชื่อ-สกุล
    $sheetXml .= '<c r="D' . $rowNum . '" t="s" s="2"><v>' . $stringIndex[(string)$m['name']] . '</v></c>';
    
    // ระดับชั้น
    $sheetXml .= '<c r="E' . $rowNum . '" t="s" s="2"><v>' . $stringIndex[(string)$m['level']] . '</v></c>';
    
    // ห้อง
    $sheetXml .= '<c r="F' . $rowNum . '" t="s" s="2"><v>' . $stringIndex[(string)$m['room']] . '</v></c>';
    
    // เลขที่
    $sheetXml .= '<c r="G' . $rowNum . '" t="s" s="2"><v>' . $stringIndex[(string)$m['number']] . '</v></c>';
    
    // ชุมนุม
    $sheetXml .= '<c r="H' . $rowNum . '" t="s" s="2"><v>' . $stringIndex[$clubName] . '</v></c>';
    
    $sheetXml .= '</row>';
    $rowNum++;
}

$sheetXml .= '</sheetData></worksheet>';
$zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

$zip->close();

// Send file
$fileSize = filesize($tmpFile);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $safeFileName . '.xlsx"');
header('Content-Length: ' . $fileSize);
header('Cache-Control: no-cache');
header('Pragma: no-cache');

readfile($tmpFile);
unlink($tmpFile);
exit;
