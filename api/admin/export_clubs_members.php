<?php
/**
 * API: Admin - Export clubs + members as XLSX
 * GET /api/admin/export_clubs_members.php
 */

declare(strict_types=1);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/auth.php';

startSession();
requireAdmin();

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'ZipArchive extension is not available';
    exit;
}

$pdo = getDB();
ensureAttendanceSchema($pdo);

$totalSessions = getClubAttendanceTotalSessions();
$passThresholdPercent = getClubAttendancePassThresholdPercent();

$clubStmt = $pdo->query("
    SELECT
        c.id,
        c.name,
        c.description,
        c.teacher_name,
        c.level_required,
        c.place,
        c.max_seats,
        c.is_active,
        COUNT(b.id) AS member_count
    FROM clubs c
    LEFT JOIN bookings b ON b.table_id = c.id
    GROUP BY c.id, c.name, c.description, c.teacher_name, c.level_required, c.place, c.max_seats, c.is_active
    ORDER BY c.id ASC
");
$clubs = $clubStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$memberStmt = $pdo->query("
    SELECT
        b.table_id AS club_id,
        c.name AS club_name,
        s.student_id,
        s.prefix,
        s.name AS student_name,
        s.level,
        s.room,
        s.number
    FROM bookings b
    INNER JOIN clubs c ON c.id = b.table_id
    INNER JOIN students s ON s.student_id = b.student_id
    ORDER BY b.table_id ASC, s.level ASC, s.room ASC, s.number ASC, s.student_id ASC
");
$members = $memberStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$attendanceStmt = $pdo->query("
    SELECT
        latest.club_id,
        latest.student_id,
        SUM(CASE WHEN latest.status IN ('present', 'late') THEN 1 ELSE 0 END) AS present_days
    FROM (
        SELECT
            ca.club_id,
            ca.student_id,
            ca.attendance_date,
            SUBSTRING_INDEX(GROUP_CONCAT(ca.status ORDER BY ca.id DESC), ',', 1) AS status
        FROM club_attendance ca
        GROUP BY ca.club_id, ca.student_id, ca.attendance_date
    ) latest
    GROUP BY latest.club_id, latest.student_id
");
$attendanceRows = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$attendanceByClubStudent = [];
foreach ($attendanceRows as $row) {
    $clubId = (int)($row['club_id'] ?? 0);
    $studentId = trim((string)($row['student_id'] ?? ''));
    if ($clubId <= 0 || $studentId === '') {
        continue;
    }

    $presentDays = (int)($row['present_days'] ?? 0);
    $attendanceByClubStudent[$clubId][$studentId] = [
        'present_days' => $presentDays,
        'present_rate' => getClubAttendanceRatePercent($presentDays, $totalSessions),
        'is_passed' => isClubAttendancePassed($presentDays, $totalSessions, $passThresholdPercent),
    ];
}

$clubSummary = [];
foreach ($members as $member) {
    $clubId = (int)($member['club_id'] ?? 0);
    $studentId = trim((string)($member['student_id'] ?? ''));
    if ($clubId <= 0 || $studentId === '') {
        continue;
    }

    if (!isset($clubSummary[$clubId])) {
        $clubSummary[$clubId] = [
            'member_count' => 0,
            'pass_count' => 0,
            'fail_count' => 0,
        ];
    }

    $clubSummary[$clubId]['member_count']++;
    $isPassed = !empty($attendanceByClubStudent[$clubId][$studentId]['is_passed']);
    if ($isPassed) {
        $clubSummary[$clubId]['pass_count']++;
    } else {
        $clubSummary[$clubId]['fail_count']++;
    }
}

$formatPercent = static function (float $value): string {
    return number_format($value, 2, '.', '') . '%';
};

$clubHeaders = [
    'ลำดับ',
    'รหัสชุมนุม',
    'ชื่อชุมนุม',
    'คำอธิบาย',
    'ครูที่ปรึกษา',
    'ระดับชั้นที่รับ',
    'สถานที่',
    'จำนวนรับ',
    'สมาชิกปัจจุบัน',
    'จำนวนนักเรียนผ่าน',
    'จำนวนนักเรียนไม่ผ่าน',
    'ร้อยละผ่าน',
    'สถานะ',
];

$clubRows = [];
$clubNo = 1;
foreach ($clubs as $club) {
    $clubId = (int)($club['id'] ?? 0);
    $summary = $clubSummary[$clubId] ?? [
        'member_count' => (int)($club['member_count'] ?? 0),
        'pass_count' => 0,
        'fail_count' => (int)($club['member_count'] ?? 0),
    ];

    $memberCount = (int)($summary['member_count'] ?? 0);
    $passCount = (int)($summary['pass_count'] ?? 0);
    $failCount = (int)($summary['fail_count'] ?? 0);
    $passRate = $memberCount > 0 ? (($passCount * 100) / $memberCount) : 0.0;

    $levelRequired = (string)($club['level_required'] ?? '');
    if ($levelRequired === '' || strtolower($levelRequired) === 'all') {
        $levelRequired = 'ทุกระดับชั้น';
    }

    $clubRows[] = [
        $clubNo++,
        $clubId,
        (string)($club['name'] ?? ''),
        (string)($club['description'] ?? ''),
        (string)($club['teacher_name'] ?? ''),
        $levelRequired,
        (string)($club['place'] ?? ''),
        (int)($club['max_seats'] ?? 0),
        $memberCount,
        $passCount,
        $failCount,
        $formatPercent($passRate),
        ((int)($club['is_active'] ?? 0) === 1) ? 'เปิดใช้งาน' : 'ปิดใช้งาน',
    ];
}

$memberHeaders = [
    'ลำดับ',
    'รหัสชุมนุม',
    'ชื่อชุมนุม',
    'รหัสนักเรียน',
    'คำนำหน้า',
    'ชื่อ-สกุล',
    'ระดับชั้น',
    'ห้อง',
    'เลขที่',
    'มาเรียน (ครั้ง)',
    'คิดเป็นร้อยละ (จาก ' . $totalSessions . ' ครั้ง)',
    'ผลการประเมิน',
];

$memberRows = [];
$memberNo = 1;
foreach ($members as $member) {
    $clubId = (int)($member['club_id'] ?? 0);
    $studentId = trim((string)($member['student_id'] ?? ''));
    $attendance = $attendanceByClubStudent[$clubId][$studentId] ?? [
        'present_days' => 0,
        'present_rate' => 0.0,
        'is_passed' => false,
    ];

    $memberRows[] = [
        $memberNo++,
        $clubId,
        (string)($member['club_name'] ?? ''),
        $studentId,
        (string)($member['prefix'] ?? ''),
        (string)($member['student_name'] ?? ''),
        (string)($member['level'] ?? ''),
        (string)($member['room'] ?? ''),
        (string)($member['number'] ?? ''),
        (int)($attendance['present_days'] ?? 0),
        $formatPercent((float)($attendance['present_rate'] ?? 0.0)),
        !empty($attendance['is_passed']) ? 'ผ่าน' : 'ไม่ผ่าน',
    ];
}

$xmlEscape = static function (string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
};

$toColumnLetter = static function (int $index): string {
    $result = '';
    while ($index > 0) {
        $mod = ($index - 1) % 26;
        $result = chr(65 + $mod) . $result;
        $index = intdiv($index - 1, 26);
    }
    return $result;
};

$sharedStrings = [];
$sharedIndex = [];
$sharedCount = 0;

$addSharedString = static function (string $value) use (&$sharedStrings, &$sharedIndex, &$sharedCount): int {
    $sharedCount++;
    if (array_key_exists($value, $sharedIndex)) {
        return $sharedIndex[$value];
    }
    $idx = count($sharedStrings);
    $sharedStrings[] = $value;
    $sharedIndex[$value] = $idx;
    return $idx;
};

$buildSheetXml = static function (
    array $headers,
    array $rows,
    array $colWidths,
    callable $addSharedString,
    callable $toColumnLetter
): string {
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
    $xml .= '<sheetFormatPr defaultRowHeight="24"/>';
    $xml .= '<cols>';
    foreach ($colWidths as $i => $width) {
        $col = $i + 1;
        $xml .= '<col min="' . $col . '" max="' . $col . '" width="' . $width . '" customWidth="1"/>';
    }
    $xml .= '</cols>';
    $xml .= '<sheetData>';

    $xml .= '<row r="1" ht="26" customHeight="1">';
    foreach ($headers as $i => $header) {
        $colRef = $toColumnLetter($i + 1) . '1';
        $si = $addSharedString((string)$header);
        $xml .= '<c r="' . $colRef . '" t="s" s="1"><v>' . $si . '</v></c>';
    }
    $xml .= '</row>';

    $rowNum = 2;
    foreach ($rows as $row) {
        $xml .= '<row r="' . $rowNum . '" ht="24" customHeight="1">';
        foreach ($row as $i => $value) {
            $ref = $toColumnLetter($i + 1) . $rowNum;
            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $ref . '" s="2"><v>' . $value . '</v></c>';
            } else {
                $si = $addSharedString((string)$value);
                $xml .= '<c r="' . $ref . '" t="s" s="2"><v>' . $si . '</v></c>';
            }
        }
        $xml .= '</row>';
        $rowNum++;
    }

    $xml .= '</sheetData>';
    $xml .= '</worksheet>';

    return $xml;
};

$sheet1Xml = $buildSheetXml(
    $clubHeaders,
    $clubRows,
    [8, 12, 30, 40, 36, 20, 24, 12, 14, 16, 18, 14, 14],
    $addSharedString,
    $toColumnLetter
);

$sheet2Xml = $buildSheetXml(
    $memberHeaders,
    $memberRows,
    [8, 12, 28, 16, 12, 26, 12, 10, 10, 14, 24, 14],
    $addSharedString,
    $toColumnLetter
);

$sharedStringsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
$sharedStringsXml .= '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="' . $sharedCount . '" uniqueCount="' . count($sharedStrings) . '">';
foreach ($sharedStrings as $value) {
    $sharedStringsXml .= '<si><t xml:space="preserve">' . $xmlEscape((string)$value) . '</t></si>';
}
$sharedStringsXml .= '</sst>';

$workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
    . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
    . '<sheets>'
    . '<sheet name="ข้อมูลชุมนุม" sheetId="1" r:id="rId1"/>'
    . '<sheet name="สมาชิกชุมนุม" sheetId="2" r:id="rId2"/>'
    . '</sheets>'
    . '</workbook>';

$stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
    . '<fonts count="2">'
    . '<font><sz val="16"/><name val="Angsana New"/></font>'
    . '<font><b/><sz val="16"/><name val="Angsana New"/></font>'
    . '</fonts>'
    . '<fills count="3">'
    . '<fill><patternFill patternType="none"/></fill>'
    . '<fill><patternFill patternType="gray125"/></fill>'
    . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
    . '</fills>'
    . '<borders count="2">'
    . '<border/>'
    . '<border>'
    . '<left style="thin"><color auto="1"/></left>'
    . '<right style="thin"><color auto="1"/></right>'
    . '<top style="thin"><color auto="1"/></top>'
    . '<bottom style="thin"><color auto="1"/></bottom>'
    . '</border>'
    . '</borders>'
    . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
    . '<cellXfs count="3">'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" applyFont="1"/>'
    . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
    . '<alignment horizontal="center" vertical="center" wrapText="1"/>'
    . '</xf>'
    . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyFont="1" applyBorder="1" applyAlignment="1">'
    . '<alignment vertical="center" wrapText="1"/>'
    . '</xf>'
    . '</cellXfs>'
    . '</styleSheet>';

$tmpFile = tempnam(sys_get_temp_dir(), 'clubs_export_');
$zip = new ZipArchive();
if ($tmpFile === false || $zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Cannot create export file';
    exit;
}

$zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
    . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
    . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
    . '</Types>');

$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
    . '</Relationships>');

$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
    . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
    . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
    . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
    . '</Relationships>');

$zip->addFromString('xl/workbook.xml', $workbookXml);
$zip->addFromString('xl/styles.xml', $stylesXml);
$zip->addFromString('xl/sharedStrings.xml', $sharedStringsXml);
$zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
$zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
$zip->close();

if (ob_get_level() > 0) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
}

$downloadName = 'clubs_members_export_' . date('Y-m-d') . '.xlsx';
$fileSize = filesize($tmpFile);

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . (string)$fileSize);
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

readfile($tmpFile);
@unlink($tmpFile);
exit;
