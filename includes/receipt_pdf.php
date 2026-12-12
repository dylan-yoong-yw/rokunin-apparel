<?php
/*
 * Package 5: Receipt PDF (FPDF library in lib/fpdf)
 * receipt_pdf_string($orderId) returns the PDF bytes – used by pages/receipt_pdf.php
 * (download) and by payment_email_result() (email attachment).
 */
require_once __DIR__ . '/payment.php';
require_once __DIR__ . '/lib/fpdf/fpdf.php';

// FPDF's built-in fonts only know Latin-1, so convert UTF-8 text safely
function pdf_text($value): string
{
    $text = str_replace(['–', '—', '·', '×'], ['-', '-', '-', 'x'], (string) ($value ?? ''));
    $out = @iconv('UTF-8', 'windows-1252//TRANSLIT', $text);
    return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $out;
}

function pdf_rm($amount): string
{
    return 'RM ' . number_format((float) $amount, 2);
}

function receipt_number(array $order): string
{
    return 'RCP-' . preg_replace('/^RKN-/', '', $order['order_code']);
}

function receipt_pdf_string(int $orderId): string
{
    $order   = payment_order($orderId);
    $items   = payment_order_items($orderId);
    $payment = payment_latest($orderId);
    $paid    = payment_is_paid($order);

    $pdf = new FPDF('P', 'mm', 'A4');
    $pdf->SetTitle('Receipt ' . $order['order_code']);
    $pdf->SetAuthor('Rokunin Apparel');
    $pdf->SetMargins(18, 18, 18);
    $pdf->SetAutoPageBreak(true, 20);
    $pdf->AddPage();

    // Header bar (navy) with brand name
    $pdf->SetFillColor(31, 56, 100);
    $pdf->Rect(0, 0, 210, 30, 'F');
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Helvetica', 'B', 18);
    $pdf->SetXY(18, 9);
    $pdf->Cell(100, 8, 'ROKUNIN APPAREL', 0, 0);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetXY(18, 18);
    $pdf->Cell(100, 5, 'Wear the Spirit of Japan  |  hello@rokunin.example', 0, 0);
    $pdf->SetFont('Helvetica', 'B', 16);
    $pdf->SetXY(120, 11);
    $pdf->Cell(72, 8, $paid ? 'OFFICIAL RECEIPT' : 'PAYMENT RECORD', 0, 0, 'R');

    // Status stamp
    $pdf->SetXY(18, 38);
    if ($paid) { $pdf->SetTextColor(30, 122, 60); $stamp = 'PAID'; }
    elseif ($order['status'] === 'cancelled') { $pdf->SetTextColor(179, 38, 30); $stamp = 'CANCELLED'; }
    else { $pdf->SetTextColor(197, 90, 17); $stamp = 'NOT YET VERIFIED - NOT A RECEIPT'; }
    $pdf->SetFont('Helvetica', 'B', 13);
    $pdf->Cell(0, 7, $stamp, 0, 1, 'R');

    // Receipt / order info (left) and customer (right)
    $pdf->SetTextColor(29, 36, 51);
    $y = 48;
    $left = [
        'Receipt no.'  => receipt_number($order),
        'Order ID'     => $order['order_code'],
        'Order date'   => date('d M Y, g:i a', strtotime($order['created_at'])),
        'Order status' => payment_status_label($order['status'])[0],
    ];
    $right = [
        'Customer' => $order['full_name'],
        'Email'    => $order['email'],
        'Phone'    => $order['phone'],
        'Delivery' => $order['delivery_method'] === 'courier' ? 'Courier' : 'Campus meet-up',
    ];
    foreach ([[18, $left], [110, $right]] as [$x, $rows]) {
        $yy = $y;
        foreach ($rows as $label => $value) {
            $pdf->SetXY($x, $yy);
            $pdf->SetFont('Helvetica', 'B', 9);
            $pdf->Cell(26, 6, pdf_text($label), 0, 0);
            $pdf->SetFont('Helvetica', '', 9);
            $pdf->Cell(56, 6, pdf_text($value), 0, 0);
            $yy += 6;
        }
    }

    // Delivery details
    $pdf->SetXY(18, $y + 28);
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->Cell(26, 6, $order['delivery_method'] === 'courier' ? 'Ship to' : 'Collection', 0, 0);
    $pdf->SetFont('Helvetica', '', 9);
    $where = $order['delivery_method'] === 'courier'
        ? $order['delivery_address']
        : trim(($order['slot_location'] ?? '') . ($order['slot_time'] ? ' - ' . date('d M Y, g:i a', strtotime($order['slot_time'])) : ''));
    $pdf->MultiCell(148, 5, pdf_text($where ?: '-'));

    // Items table
    $pdf->Ln(4);
    $pdf->SetFillColor(238, 241, 246);
    $pdf->SetFont('Helvetica', 'B', 9);
    $pdf->Cell(84, 8, 'Item', 1, 0, 'L', true);
    $pdf->Cell(18, 8, 'Size', 1, 0, 'C', true);
    $pdf->Cell(16, 8, 'Qty', 1, 0, 'C', true);
    $pdf->Cell(28, 8, 'Unit price', 1, 0, 'R', true);
    $pdf->Cell(28, 8, 'Amount', 1, 1, 'R', true);
    $pdf->SetFont('Helvetica', '', 9);
    $subtotal = 0;
    foreach ($items as $it) {
        $pdf->Cell(84, 7, pdf_text($it['name']), 1, 0);
        $pdf->Cell(18, 7, pdf_text($it['size_label']), 1, 0, 'C');
        $pdf->Cell(16, 7, (string) (int) $it['quantity'], 1, 0, 'C');
        $pdf->Cell(28, 7, pdf_rm($it['unit_price']), 1, 0, 'R');
        $pdf->Cell(28, 7, pdf_rm($it['line_total']), 1, 1, 'R');
        $subtotal += (float) $it['line_total'];
    }
    // Totals
    $pdf->Cell(118, 7, '', 0, 0);
    $pdf->Cell(28, 7, 'Subtotal', 1, 0, 'R');
    $pdf->Cell(28, 7, pdf_rm($subtotal), 1, 1, 'R');
    $pdf->Cell(118, 7, '', 0, 0);
    $pdf->Cell(28, 7, 'Delivery fee', 1, 0, 'R');
    $pdf->Cell(28, 7, pdf_rm($order['delivery_fee']), 1, 1, 'R');
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->Cell(118, 8, '', 0, 0);
    $pdf->SetFillColor(197, 90, 17);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->Cell(28, 8, 'TOTAL', 1, 0, 'R', true);
    $pdf->Cell(28, 8, pdf_rm($order['total_amount']), 1, 1, 'R', true);
    $pdf->SetTextColor(29, 36, 51);

    // Payment / transaction details
    $pdf->Ln(6);
    $pdf->SetFont('Helvetica', 'B', 11);
    $pdf->Cell(0, 7, 'Payment details', 0, 1);
    $pdf->SetFont('Helvetica', '', 9);
    $rows = [
        'Method'        => 'DuitNow QR (manual verification)',
        'Reference no.' => $payment['reference_no'] ?? '-',
        'Submitted on'  => $payment ? date('d M Y, g:i a', strtotime($payment['created_at'])) : '-',
        'Status'        => $payment ? payment_status_label($payment['status'])[0] : 'No payment yet',
    ];
    if ($payment && $payment['verified_at']) {
        $rows['Checked on'] = date('d M Y, g:i a', strtotime($payment['verified_at']))
            . ($payment['verified_by_name'] ? ' by ' . $payment['verified_by_name'] : '');
    }
    foreach ($rows as $label => $value) {
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(30, 6, pdf_text($label), 0, 0);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->Cell(0, 6, pdf_text($value), 0, 1);
    }

    // Footer note
    $pdf->Ln(8);
    $pdf->SetFont('Helvetica', 'I', 8);
    $pdf->SetTextColor(90, 90, 90);
    $pdf->MultiCell(0, 4.5, pdf_text('This document was generated by the Rokunin Apparel web system on '
        . date('d M Y, g:i a') . '. ' . ($paid
            ? 'Thank you for your purchase!'
            : 'It becomes an official receipt only after our team verifies your payment.')));

    return $pdf->Output('S');
}
