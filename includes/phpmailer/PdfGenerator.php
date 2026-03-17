<?php
/**
 * Mwambo PDF Generator Class
 * Generates PDF documents without external libraries
 * For Mwambo Accounts System
 */

class MwamboPdf {
    private $pdf_content;
    private $page_width = 595; // A4 width in points (72 points per inch)
    private $page_height = 842; // A4 height in points
    private $left_margin = 50;
    private $right_margin = 50;
    private $top_margin = 50;
    $this->bottom_margin = 50;
    private $y_position;
    private $page_number = 1;
    private $fonts = [];
    private $colors = [];
    private $company_info;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->company_info = getCompanyInfo();
        $this->initializePDF();
    }
    
    /**
     * Initialize PDF with headers
     */
    private function initializePDF() {
        $this->pdf_content = "%PDF-1.4\n";
        $this->y_position = $this->top_margin;
        
        // Initialize default colors
        $this->colors = [
            'black' => [0, 0, 0],
            'white' => [255, 255, 255],
            'navy' => [15, 28, 50], // #0f1c32
            'blue' => [77, 171, 247], // #4dabf7
            'green' => [40, 167, 69],
            'orange' => [255, 193, 7],
            'red' => [220, 53, 69],
            'gray' => [128, 128, 128],
            'lightgray' => [240, 240, 240]
        ];
        
        // Initialize fonts
        $this->fonts = [
            'helvetica' => [
                'name' => 'Helvetica',
                'family' => 'Helvetica',
                'size' => 12
            ],
            'helvetica-bold' => [
                'name' => 'Helvetica-Bold',
                'family' => 'Helvetica',
                'size' => 12
            ]
        ];
    }
    
    /**
     * Add PDF object
     */
    private function addObject($content) {
        static $object_count = 1;
        $object_number = $object_count++;
        $this->pdf_content .= "$object_number 0 obj\n";
        $this->pdf_content .= "<<\n";
        $this->pdf_content .= $content;
        $this->pdf_content .= ">>\n";
        $this->pdf_content .= "endobj\n\n";
        
        return $object_number;
    }
    
    /**
     * Add text to PDF
     */
    private function addText($text, $x, $y, $font = 'helvetica', $size = 12, $color = 'black') {
        $text = $this->escapeText($text);
        $rgb = $this->colors[$color] ?? $this->colors['black'];
        
        $content = sprintf(
            "BT\n/F%s %d Tf\n%d %d %d rg\n%d %d Td\n(%s) Tj\nET\n",
            $this->fonts[$font]['name'],
            $size,
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $x,
            $y,
            $text
        );
        
        return $content;
    }
    
    /**
     * Add line to PDF
     */
    private function addLine($x1, $y1, $x2, $y2, $width = 1, $color = 'black') {
        $rgb = $this->colors[$color] ?? $this->colors['black'];
        
        $content = sprintf(
            "%d %d %d RG\n%d w\n%d %d m\n%d %d l\nS\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $width,
            $x1,
            $y1,
            $x2,
            $y2
        );
        
        return $content;
    }
    
    /**
     * Add rectangle to PDF
     */
    private function addRect($x, $y, $width, $height, $fill = false, $color = 'black', $border_color = null) {
        $rgb = $this->colors[$color] ?? $this->colors['black'];
        
        if ($fill) {
            $content = sprintf(
                "%d %d %d rg\n%d %d %d %d re\nf\n",
                $rgb[0],
                $rgb[1],
                $rgb[2],
                $x,
                $y,
                $width,
                $height
            );
        } else {
            $border_rgb = $border_color ? $this->colors[$border_color] : $rgb;
            $content = sprintf(
                "%d %d %d RG\n%d %d %d %d re\nS\n",
                $border_rgb[0],
                $border_rgb[1],
                $border_rgb[2],
                $x,
                $y,
                $width,
                $height
            );
        }
        
        return $content;
    }
    
    /**
     * Escape text for PDF
     */
    private function escapeText($text) {
        $text = str_replace(['(', ')', '\\'], ['\\(', '\\)', '\\\\'], $text);
        return $text;
    }
    
    /**
     * Add company header to PDF
     */
    private function addCompanyHeader() {
        $header_content = '';
        $logo_y = $this->y_position;
        
        // Company name and details
        $header_content .= $this->addText(
            $this->company_info['name'],
            $this->left_margin,
            $logo_y + 20,
            'helvetica-bold',
            16,
            'navy'
        );
        
        $header_content .= $this->addText(
            $this->company_info['address'],
            $this->left_margin,
            $logo_y + 5,
            'helvetica',
            10,
            'gray'
        );
        
        $header_content .= $this->addText(
            'Tel: ' . $this->company_info['phone'] . ' | Email: ' . $this->company_info['email'],
            $this->left_margin,
            $logo_y - 5,
            'helvetica',
            9,
            'gray'
        );
        
        // Divider line
        $header_content .= $this->addLine(
            $this->left_margin,
            $logo_y - 15,
            $this->page_width - $this->right_margin,
            $logo_y - 15,
            1,
            'blue'
        );
        
        $this->y_position = $logo_y - 25;
        
        return $header_content;
    }
    
    /**
     * Add page footer with page number
     */
    private function addFooter() {
        $footer_y = $this->page_height - $this->bottom_margin + 20;
        
        $footer_content = $this->addLine(
            $this->left_margin,
            $footer_y,
            $this->page_width - $this->right_margin,
            $footer_y,
            0.5,
            'gray'
        );
        
        $footer_content .= $this->addText(
            'Page ' . $this->page_number,
            $this->page_width - $this->right_margin - 40,
            $footer_y - 10,
            'helvetica',
            8,
            'gray'
        );
        
        $footer_content .= $this->addText(
            'Generated on: ' . date('d/m/Y H:i'),
            $this->left_margin,
            $footer_y - 10,
            'helvetica',
            8,
            'gray'
        );
        
        return $footer_content;
    }
    
    /**
     * Generate invoice PDF
     */
    public function generateInvoice($invoice_data, $invoice_items, $company_data) {
        $this->initializePDF();
        $content = '';
        
        // Add header
        $content .= $this->addCompanyHeader();
        
        // Invoice title and details
        $content .= $this->addText(
            'INVOICE',
            $this->page_width - $this->right_margin - 100,
            $this->y_position + 20,
            'helvetica-bold',
            20,
            'navy'
        );
        
        $content .= $this->addText(
            'Invoice #: ' . $invoice_data['invoice_number'],
            $this->page_width - $this->right_margin - 150,
            $this->y_position,
            'helvetica-bold',
            11,
            'black'
        );
        
        $content .= $this->addText(
            'Date: ' . formatDate($invoice_data['invoice_date']),
            $this->page_width - $this->right_margin - 150,
            $this->y_position - 15,
            'helvetica',
            10,
            'gray'
        );
        
        $content .= $this->addText(
            'Due Date: ' . formatDate($invoice_data['due_date']),
            $this->page_width - $this->right_margin - 150,
            $this->y_position - 30,
            'helvetica',
            10,
            'red'
        );
        
        $this->y_position -= 50;
        
        // Bill To section
        $content .= $this->addText(
            'Bill To:',
            $this->left_margin,
            $this->y_position,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            $invoice_data['customer_name'],
            $this->left_margin,
            $this->y_position - 15,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            $invoice_data['customer_address'] ?? '',
            $this->left_margin,
            $this->y_position - 30,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            'Tel: ' . ($invoice_data['customer_phone'] ?? ''),
            $this->left_margin,
            $this->y_position - 45,
            'helvetica',
            10,
            'black'
        );
        
        $this->y_position -= 70;
        
        // Items table header
        $table_x = $this->left_margin;
        $table_width = $this->page_width - $this->left_margin - $this->right_margin;
        
        // Table header background
        $content .= $this->addRect(
            $table_x,
            $this->y_position,
            $table_width,
            20,
            true,
            'navy'
        );
        
        // Table headers
        $col_positions = [
            '#' => $table_x + 10,
            'Description' => $table_x + 50,
            'Qty' => $table_x + 250,
            'Unit Price' => $table_x + 300,
            'Discount' => $table_x + 370,
            'VAT' => $table_x + 430,
            'Total' => $table_x + 490
        ];
        
        $content .= $this->addText('#', $col_positions['#'], $this->y_position + 5, 'helvetica-bold', 10, 'white');
        $content .= $this->addText('Description', $col_positions['Description'], $this->y_position + 5, 'helvetica-bold', 10, 'white');
        $content .= $this->addText('Qty', $col_positions['Qty'], $this->y_position + 5, 'helvetica-bold', 10, 'white');
        $content .= $this->addText('Unit Price', $col_positions['Unit Price'], $this->y_position + 5, 'helvetica-bold', 10, 'white');
        $content .= $this->addText('Discount', $col_positions['Discount'], $this->y_position + 5, 'helvetica-bold', 10, 'white');
        $content .= $this->addText('VAT', $col_positions['VAT'], $this->y_position + 5, 'helvetica-bold', 10, 'white');
        $content .= $this->addText('Total', $col_positions['Total'], $this->y_position + 5, 'helvetica-bold', 10, 'white');
        
        $this->y_position -= 25;
        
        // Table rows
        $row_count = 0;
        $subtotal = 0;
        $total_vat = 0;
        $total_discount = 0;
        
        foreach ($invoice_items as $item) {
            $row_y = $this->y_position - ($row_count * 20);
            
            // Alternate row background
            if ($row_count % 2 == 0) {
                $content .= $this->addRect(
                    $table_x,
                    $row_y - 2,
                    $table_width,
                    20,
                    true,
                    'lightgray'
                );
            }
            
            $line_total = $item['quantity'] * $item['unit_price'];
            $discount_amount = $line_total * ($item['discount_percent'] / 100);
            $vat_amount = ($line_total - $discount_amount) * ($item['vat_rate'] / 100);
            $item_total = $line_total - $discount_amount + $vat_amount;
            
            $content .= $this->addText(
                ($row_count + 1) . '',
                $col_positions['#'],
                $row_y,
                'helvetica',
                9,
                'black'
            );
            
            $content .= $this->addText(
                substr($item['description'], 0, 30),
                $col_positions['Description'],
                $row_y,
                'helvetica',
                9,
                'black'
            );
            
            $content .= $this->addText(
                $item['quantity'] . '',
                $col_positions['Qty'],
                $row_y,
                'helvetica',
                9,
                'black'
            );
            
            $content .= $this->addText(
                formatCurrency($item['unit_price']),
                $col_positions['Unit Price'],
                $row_y,
                'helvetica',
                9,
                'black'
            );
            
            $content .= $this->addText(
                $item['discount_percent'] . '%',
                $col_positions['Discount'],
                $row_y,
                'helvetica',
                9,
                'black'
            );
            
            $content .= $this->addText(
                $item['vat_rate'] . '%',
                $col_positions['VAT'],
                $row_y,
                'helvetica',
                9,
                'black'
            );
            
            $content .= $this->addText(
                formatCurrency($item_total),
                $col_positions['Total'],
                $row_y,
                'helvetica-bold',
                9,
                'black'
            );
            
            $subtotal += $line_total;
            $total_discount += $discount_amount;
            $total_vat += $vat_amount;
            $row_count++;
        }
        
        $this->y_position -= ($row_count * 20) + 30;
        
        // Totals section
        $totals_x = $table_x + 350;
        
        $content .= $this->addText(
            'Subtotal:',
            $totals_x,
            $this->y_position,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            formatCurrency($subtotal),
            $totals_x + 100,
            $this->y_position,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            'Discount:',
            $totals_x,
            $this->y_position - 15,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            formatCurrency($total_discount),
            $totals_x + 100,
            $this->y_position - 15,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            'VAT Amount:',
            $totals_x,
            $this->y_position - 30,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            formatCurrency($total_vat),
            $totals_x + 100,
            $this->y_position - 30,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addLine(
            $totals_x,
            $this->y_position - 40,
            $totals_x + 150,
            $this->y_position - 40,
            1,
            'black'
        );
        
        $content .= $this->addText(
            'TOTAL:',
            $totals_x,
            $this->y_position - 55,
            'helvetica-bold',
            12,
            'navy'
        );
        
        $total_amount = $subtotal - $total_discount + $total_vat;
        $content .= $this->addText(
            formatCurrency($total_amount),
            $totals_x + 100,
            $this->y_position - 55,
            'helvetica-bold',
            12,
            'navy'
        );
        
        // Payment status
        $status_color = [
            'Paid' => 'green',
            'Pending' => 'orange',
            'Overdue' => 'red'
        ][$invoice_data['status']] ?? 'orange';
        
        $content .= $this->addRect(
            $this->page_width - $this->right_margin - 120,
            $this->y_position - 80,
            100,
            30,
            true,
            $status_color
        );
        
        $content .= $this->addText(
            strtoupper($invoice_data['status']),
            $this->page_width - $this->right_margin - 90,
            $this->y_position - 65,
            'helvetica-bold',
            14,
            'white'
        );
        
        // Footer
        $content .= $this->addFooter();
        
        // Build PDF structure
        $objects = [];
        $objects[] = $this->addObject("/Type /Catalog /Pages 2 0 R");
        
        // Pages object
        $page_content = "/Type /Page\n/Parent 2 0 R\n/MediaBox [0 0 {$this->page_width} {$this->page_height}]\n/Contents 3 0 R\n/Resources << /Font << ";
        foreach ($this->fonts as $key => $font) {
            $page_content .= "/F{$font['name']} /{$font['name']} ";
        }
        $page_content .= ">> >>";
        $objects[] = $this->addObject($page_content);
        
        // Content object
        $content_obj = "stream\n" . $content . "\nendstream";
        $objects[] = $this->addObject($content_obj);
        
        // Build cross-reference table
        $start_xref = strlen($this->pdf_content);
        $xref = "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        
        foreach ($objects as $offset) {
            $xref .= sprintf("%010d 00000 n \n", $offset);
        }
        
        $this->pdf_content .= $xref;
        $this->pdf_content .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $this->pdf_content .= "startxref\n$start_xref\n%%EOF";
        
        return $this->pdf_content;
    }
    
    /**
     * Generate quotation PDF
     */
    public function generateQuotation($quotation_data, $quotation_items, $company_data) {
        // Similar to invoice but with quotation-specific elements
        $pdf = $this->generateInvoice($quotation_data, $quotation_items, $company_data);
        
        // Replace INVOICE with QUOTATION
        $pdf = str_replace('INVOICE', 'QUOTATION', $pdf);
        
        // Add valid until date
        // This is a simplified version - in production you'd modify the generateInvoice method
        // to accept a type parameter and handle quotations differently
        
        return $pdf;
    }
    
    /**
     * Generate payslip PDF
     */
    public function generatePayslip($payroll_data, $employee_data, $company_data) {
        $this->initializePDF();
        $content = '';
        
        // Add header
        $content .= $this->addCompanyHeader();
        
        // Payslip title
        $content .= $this->addText(
            'PAYSLIP',
            $this->page_width / 2 - 40,
            $this->y_position + 20,
            'helvetica-bold',
            24,
            'navy'
        );
        
        $this->y_position += 40;
        
        // Employee details box
        $box_x = $this->left_margin;
        $box_width = $this->page_width - $this->left_margin - $this->right_margin;
        
        $content .= $this->addRect($box_x, $this->y_position, $box_width, 70, false, 'navy');
        
        $content .= $this->addText(
            'Employee Details',
            $box_x + 10,
            $this->y_position + 55,
            'helvetica-bold',
            12,
            'navy'
        );
        
        $content .= $this->addText(
            'Name: ' . $employee_data['full_name'],
            $box_x + 20,
            $this->y_position + 40,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            'Employee ID: ' . $employee_data['employee_id'],
            $box_x + 20,
            $this->y_position + 25,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            'Department: ' . $employee_data['department'],
            $box_x + 250,
            $this->y_position + 40,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            'Position: ' . $employee_data['position'],
            $box_x + 250,
            $this->y_position + 25,
            'helvetica',
            10,
            'black'
        );
        
        $content .= $this->addText(
            'Pay Period: ' . $payroll_data['period'],
            $box_x + 20,
            $this->y_position + 10,
            'helvetica-bold',
            10,
            'navy'
        );
        
        $this->y_position -= 90;
        
        // Two column layout for earnings and deductions
        $col1_x = $this->left_margin;
        $col2_x = $this->left_margin + 300;
        
        // Earnings section
        $content .= $this->addRect($col1_x, $this->y_position, 250, 200, true, 'lightgray');
        
        $content .= $this->addText(
            'EARNINGS',
            $col1_x + 80,
            $this->y_position - 10,
            'helvetica-bold',
            14,
            'navy'
        );
        
        $earnings_y = $this->y_position - 30;
        
        $earnings_items = [
            'Basic Salary' => $payroll_data['basic_salary'],
            'Housing Allowance' => $payroll_data['housing_allowance'] ?? 0,
            'Transport Allowance' => $payroll_data['transport_allowance'] ?? 0,
            'Other Allowances' => $payroll_data['other_allowances'] ?? 0
        ];
        
        $gross_pay = 0;
        foreach ($earnings_items as $label => $amount) {
            $content .= $this->addText(
                $label . ':',
                $col1_x + 20,
                $earnings_y,
                'helvetica',
                10,
                'black'
            );
            
            $content .= $this->addText(
                formatCurrency($amount),
                $col1_x + 180,
                $earnings_y,
                'helvetica',
                10,
                'black'
            );
            
            $gross_pay += $amount;
            $earnings_y -= 15;
        }
        
        $content .= $this->addLine(
            $col1_x + 20,
            $earnings_y + 5,
            $col1_x + 230,
            $earnings_y + 5,
            1,
            'black'
        );
        
        $content .= $this->addText(
            'GROSS PAY:',
            $col1_x + 20,
            $earnings_y - 10,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            formatCurrency($gross_pay),
            $col1_x + 180,
            $earnings_y - 10,
            'helvetica-bold',
            11,
            'navy'
        );
        
        // Deductions section
        $content .= $this->addRect($col2_x, $this->y_position, 250, 200, true, 'lightgray');
        
        $content .= $this->addText(
            'DEDUCTIONS',
            $col2_x + 70,
            $this->y_position - 10,
            'helvetica-bold',
            14,
            'navy'
        );
        
        $deductions_y = $this->y_position - 30;
        
        $deductions_items = [
            'PAYE Tax' => $payroll_data['paye_tax'],
            'Pension' => $payroll_data['pension'],
            'Loan Deduction' => $payroll_data['loan_deduction'] ?? 0,
            'Other Deductions' => $payroll_data['other_deductions'] ?? 0
        ];
        
        $total_deductions = 0;
        foreach ($deductions_items as $label => $amount) {
            $content .= $this->addText(
                $label . ':',
                $col2_x + 20,
                $deductions_y,
                'helvetica',
                10,
                'black'
            );
            
            $content .= $this->addText(
                formatCurrency($amount),
                $col2_x + 180,
                $deductions_y,
                'helvetica',
                10,
                'black'
            );
            
            $total_deductions += $amount;
            $deductions_y -= 15;
        }
        
        $content .= $this->addLine(
            $col2_x + 20,
            $deductions_y + 5,
            $col2_x + 230,
            $deductions_y + 5,
            1,
            'black'
        );
        
        $content .= $this->addText(
            'TOTAL DEDUCTIONS:',
            $col2_x + 20,
            $deductions_y - 10,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            formatCurrency($total_deductions),
            $col2_x + 180,
            $deductions_y - 10,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $this->y_position -= 220;
        
        // Net Pay
        $net_pay = $gross_pay - $total_deductions;
        
        $content .= $this->addRect(
            $this->left_margin + 150,
            $this->y_position,
            300,
            50,
            true,
            'navy'
        );
        
        $content .= $this->addText(
            'NET PAY:',
            $this->left_margin + 200,
            $this->y_position + 30,
            'helvetica-bold',
            16,
            'white'
        );
        
        $content .= $this->addText(
            formatCurrency($net_pay),
            $this->left_margin + 350,
            $this->y_position + 30,
            'helvetica-bold',
            20,
            'white'
        );
        
        // Confidential watermark
        $content .= $this->addText(
            'CONFIDENTIAL',
            $this->page_width / 2 - 80,
            $this->page_height / 2,
            'helvetica-bold',
            60,
            'lightgray'
        );
        
        // Footer
        $content .= $this->addFooter();
        
        // Build PDF structure (similar to invoice)
        $objects = [];
        $objects[] = $this->addObject("/Type /Catalog /Pages 2 0 R");
        
        $page_content = "/Type /Page\n/Parent 2 0 R\n/MediaBox [0 0 {$this->page_width} {$this->page_height}]\n/Contents 3 0 R\n/Resources << /Font << ";
        foreach ($this->fonts as $key => $font) {
            $page_content .= "/F{$font['name']} /{$font['name']} ";
        }
        $page_content .= ">> >>";
        $objects[] = $this->addObject($page_content);
        
        $content_obj = "stream\n" . $content . "\nendstream";
        $objects[] = $this->addObject($content_obj);
        
        $start_xref = strlen($this->pdf_content);
        $xref = "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        
        foreach ($objects as $offset) {
            $xref .= sprintf("%010d 00000 n \n", $offset);
        }
        
        $this->pdf_content .= $xref;
        $this->pdf_content .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $this->pdf_content .= "startxref\n$start_xref\n%%EOF";
        
        return $this->pdf_content;
    }
    
    /**
     * Generate payment receipt PDF
     */
    public function generateReceipt($payment_data, $company_data) {
        $this->initializePDF();
        $content = '';
        
        // Add header
        $content .= $this->addCompanyHeader();
        
        // Receipt title
        $content .= $this->addText(
            'RECEIPT',
            $this->page_width / 2 - 40,
            $this->y_position + 20,
            'helvetica-bold',
            24,
            'navy'
        );
        
        $content .= $this->addText(
            'Receipt #: ' . $payment_data['receipt_number'],
            $this->page_width / 2 - 60,
            $this->y_position,
            'helvetica',
            12,
            'black'
        );
        
        $this->y_position += 40;
        
        // Receipt details
        $details_y = $this->y_position;
        
        $content .= $this->addText(
            'Received from:',
            $this->left_margin,
            $details_y,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            $payment_data['customer_name'],
            $this->left_margin + 100,
            $details_y,
            'helvetica',
            11,
            'black'
        );
        
        $content .= $this->addText(
            'Date:',
            $this->left_margin,
            $details_y - 20,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            formatDate($payment_data['payment_date']),
            $this->left_margin + 100,
            $details_y - 20,
            'helvetica',
            11,
            'black'
        );
        
        $content .= $this->addText(
            'Amount:',
            $this->left_margin,
            $details_y - 40,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            formatCurrency($payment_data['amount']),
            $this->left_margin + 100,
            $details_y - 40,
            'helvetica-bold',
            14,
            'green'
        );
        
        $content .= $this->addText(
            'Payment Method:',
            $this->left_margin,
            $details_y - 60,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            $payment_data['payment_method'],
            $this->left_margin + 100,
            $details_y - 60,
            'helvetica',
            11,
            'black'
        );
        
        $content .= $this->addText(
            'For Invoice(s):',
            $this->left_margin,
            $details_y - 80,
            'helvetica-bold',
            11,
            'navy'
        );
        
        $content .= $this->addText(
            $payment_data['invoice_numbers'],
            $this->left_margin + 100,
            $details_y - 80,
            'helvetica',
            11,
            'black'
        );
        
        $this->y_position = $details_y - 120;
        
        // Signature area
        $content .= $this->addLine(
            $this->left_margin,
            $this->y_position,
            $this->left_margin + 200,
            $this->y_position,
            1,
            'black'
        );
        
        $content .= $this->addText(
            'Authorized Signature',
            $this->left_margin + 50,
            $this->y_position - 15,
            'helvetica',
            9,
            'gray'
        );
        
        $content .= $this->addLine(
            $this->page_width - $this->right_margin - 200,
            $this->y_position,
            $this->page_width - $this->right_margin,
            $this->y_position,
            1,
            'black'
        );
        
        $content .= $this->addText(
            'Customer Signature',
            $this->page_width - $this->right_margin - 150,
            $this->y_position - 15,
            'helvetica',
            9,
            'gray'
        );
        
        // Thank you note
        $content .= $this->addText(
            'Thank you for your business!',
            $this->page_width / 2 - 70,
            $this->y_position - 50,
            'helvetica-bold',
            14,
            'navy'
        );
        
        // Footer
        $content .= $this->addFooter();
        
        // Build PDF structure (similar to invoice)
        $objects = [];
        $objects[] = $this->addObject("/Type /Catalog /Pages 2 0 R");
        
        $page_content = "/Type /Page\n/Parent 2 0 R\n/MediaBox [0 0 {$this->page_width} {$this->page_height}]\n/Contents 3 0 R\n/Resources << /Font << ";
        foreach ($this->fonts as $key => $font) {
            $page_content .= "/F{$font['name']} /{$font['name']} ";
        }
        $page_content .= ">> >>";
        $objects[] = $this->addObject($page_content);
        
        $content_obj = "stream\n" . $content . "\nendstream";
        $objects[] = $this->addObject($content_obj);
        
        $start_xref = strlen($this->pdf_content);
        $xref = "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        
        foreach ($objects as $offset) {
            $xref .= sprintf("%010d 00000 n \n", $offset);
        }
        
        $this->pdf_content .= $xref;
        $this->pdf_content .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $this->pdf_content .= "startxref\n$start_xref\n%%EOF";
        
        return $this->pdf_content;
    }
    
    /**
     * Save PDF to file
     */
    public function savePdf($pdf_content, $filename, $directory) {
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        
        $filepath = rtrim($directory, '/') . '/' . $filename . '.pdf';
        file_put_contents($filepath, $pdf_content);
        
        return $filepath;
    }
    
    /**
     * Output PDF for download
     */
    public function downloadPdf($pdf_content, $filename) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
        header('Content-Length: ' . strlen($pdf_content));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        
        echo $pdf_content;
        exit;
    }
    
    /**
     * Output PDF for inline viewing
     */
    public function viewPdf($pdf_content, $filename) {
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '.pdf"');
        header('Content-Length: ' . strlen($pdf_content));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        
        echo $pdf_content;
        exit;
    }
}