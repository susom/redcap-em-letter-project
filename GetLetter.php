<?php
namespace Stanford\LetterProject;

/** @var \Stanford\LetterProject\LetterProject $module */

include_once "LetterPDF.php";
use Stanford\LetterProject\LetterPDF;
use REDCap;


if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$record_id = isset($_REQUEST['id']) ? (string) $_REQUEST['id'] : '';

// GetLetter is a no-auth page. Without a REDCap login (NOAUTH), only the record this browser session
// logged into through ProxyLetterReconciliation.php may be retrieved. Staff use the project link, which is
// an authenticated page (REDCap login plus the framework's link check).
if (defined('NOAUTH')) {
    $portal_record = (string) ($_SESSION['letter_portal_record'] ?? '');
    $portal_pid    = (string) ($_SESSION['letter_portal_pid'] ?? '');
    if ($record_id === '' || $record_id !== $portal_record || $portal_pid !== (string) $module->getProjectId()) {
        http_response_code(403);
        exit('Not authorized. Please log in again using the link in your email.');
    }
}

$date = date('Ymd_his', time());
$fname = 'LETTER_PROJECT_'.$record_id_.'_' . $date . '.pdf';

$pdf = $module->setupLetter($record_id);


$action = $_REQUEST['action'];

switch ($action) {
    case 'P':
        $pdf->IncludeJS("print();");
        $pdf->Output($fname, 'I');
        break;
    case 'D':
        $pdf->Output($fname, 'D');
        break;
    default:
        $pdf->Output($fname, 'I');
}
