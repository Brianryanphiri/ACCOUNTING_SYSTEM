<?php
/**
 * Mwambo Mailer Class
 * Handles all email sending using PHPMailer
 * For Mwambo Accounts System
 */

require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';
require_once __DIR__ . '/phpmailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class MwamboMailer
{
    private $conn;
    private $mail;
    private $company_info;

    /**
     * Constructor - loads SMTP settings from database
     * @param mysqli $conn Database connection
     */
    public function __construct($conn)
    {
        $this->conn = $conn;
        $this->company_info = getCompanyInfo();
        $this->initializeMailer();
    }

    /**
     * Initialize PHPMailer with SMTP settings
     */
    private function initializeMailer()
    {
        $this->mail = new PHPMailer(true);

        // Server settings
        $this->mail->isSMTP();
        $this->mail->Host = getSetting('smtp_host', 'smtp.gmail.com');
        $this->mail->SMTPAuth = true;
        $this->mail->Username = getSetting('smtp_username', 'chisomoimfa@gmail.com');
        $this->mail->Password = getSetting('smtp_password', 'xjbcxsdptrwzhpeq');
        $this->mail->SMTPSecure = getSetting('smtp_encryption', 'tls');
        $this->mail->Port = getSetting('smtp_port', 587);

        // Default settings
        $this->mail->CharSet = 'UTF-8';
        $this->mail->isHTML(true);
        $this->mail->setFrom(
            getSetting('company_email', 'mwambo2.0.2.0@gmail.com'),
            getSetting('company_name', 'Mwambo Accounts')
        );
    }

    /**
     * Get email HTML template
     */
    private function getEmailTemplate($content, $title = '')
    {
        $logo_url = $this->company_info['logo'];
        $company_name = $this->company_info['name'];
        $company_address = $this->company_info['address'];
        $company_phone = $this->company_info['phone'];
        $company_email = $this->company_info['email'];

        return '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>' . $title . '</title>
        </head>
        <body style="margin:0; padding:0; font-family: Arial, Helvetica, sans-serif; background-color:#f4f4f4;">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f4f4f4" style="padding:20px;">
                <tr>
                    <td align="center">
                        <table width="600" cellpadding="0" cellspacing="0" border="0" style="background-color:#ffffff; border-radius:8px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,0.1);">
                            <!-- Header -->
                            <tr>
                                <td bgcolor="#0f1c32" style="padding:20px;">
                                    <table width="100%" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td width="60">
                                                <img src="' . $logo_url . '" alt="' . $company_name . '" width="50" height="50" style="display:block; border-radius:4px;">
                                            </td>
                                            <td>
                                                <h1 style="color:#ffffff; margin:0; font-size:24px; font-weight:300;">' . $company_name . '</h1>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            
                            <!-- Content -->
                            <tr>
                                <td style="padding:30px; background-color:#ffffff;">
                                    ' . $content . '
                                </td>
                            </tr>
                            
                            <!-- Footer -->
                            <tr>
                                <td bgcolor="#f8f9fa" style="padding:20px; border-top:1px solid #e9ecef;">
                                    <table width="100%" cellpadding="0" cellspacing="0" border="0">
                                        <tr>
                                            <td style="color:#6c757d; font-size:13px; text-align:center;">
                                                <p style="margin:0 0 10px 0;">
                                                    ' . $company_name . '<br>
                                                    ' . $company_address . '<br>
                                                    Phone: ' . $company_phone . ' | Email: ' . $company_email . '
                                                </p>
                                                <p style="margin:0; font-size:11px;">
                                                    &copy; ' . date('Y') . ' ' . $company_name . '. All rights reserved.
                                                </p>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>';
    }

    /**
     * Log email to database
     */
    private function logEmail($to_email, $to_name, $subject, $body, $status, $error_message = '')
    {
        $stmt = $this->conn->prepare("
            INSERT INTO email_log (to_email, to_name, subject, body, status, error_message, sent_at) 
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("ssssss", $to_email, $to_name, $subject, $body, $status, $error_message);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Send email
     */
    public function send($to_email, $to_name, $subject, $html_body, $plain_body = '')
    {
        try {
            // Clear addresses
            $this->mail->clearAddresses();
            $this->mail->clearAttachments();

            // Add recipient
            $this->mail->addAddress($to_email, $to_name);

            // Email content
            $this->mail->Subject = $subject;
            $this->mail->Body = $this->getEmailTemplate($html_body, $subject);
            $this->mail->AltBody = $plain_body ?: strip_tags($html_body);

            // Send
            $this->mail->send();

            // Log success
            $this->logEmail($to_email, $to_name, $subject, $html_body, 'Sent');

            return ['success' => true, 'message' => 'Email sent successfully'];

        } catch (Exception $e) {
            // Log error
            $this->logEmail($to_email, $to_name, $subject, $html_body, 'Failed', $this->mail->ErrorInfo);

            return ['success' => false, 'message' => 'Email could not be sent: ' . $this->mail->ErrorInfo];
        }
    }

    /**
     * Send invoice email with PDF
     */
    public function sendInvoice($to_email, $to_name, $invoice_number, $pdf_path)
    {
        $amount = formatCurrency(0); // You would fetch the actual amount
        $html = '
            <h2 style="color:#0f1c32; margin-top:0;">Thank you for your business</h2>
            <p style="font-size:16px; line-height:1.5;">Dear ' . $to_name . ',</p>
            <p style="font-size:16px; line-height:1.5;">Your invoice <strong>#' . $invoice_number . '</strong> for <strong>' . $amount . '</strong> is attached to this email.</p>
            <div style="background-color:#f8f9fa; border-left:4px solid #4dabf7; padding:15px; margin:20px 0;">
                <p style="margin:5px 0; font-size:14px;"><strong>Invoice Number:</strong> ' . $invoice_number . '</p>
                <p style="margin:5px 0; font-size:14px;"><strong>Amount:</strong> ' . $amount . '</p>
                <p style="margin:5px 0; font-size:14px;"><strong>Due Date:</strong> ' . date('d/m/Y') . '</p>
            </div>
            <p style="font-size:16px; line-height:1.5;">Please find the PDF invoice attached. You can also log in to your account to view and pay this invoice online.</p>
            <p style="font-size:16px; line-height:1.5;">Payment instructions:</p>
            <ul style="font-size:14px; color:#666;">
                <li>Bank: NBS Bank</li>
                <li>Account Name: Mwambo Accounts</li>
                <li>Account Number: 1234567890</li>
                <li>Branch: Lilongwe</li>
            </ul>
            <p style="font-size:16px; line-height:1.5;">If you have any questions, please don\'t hesitate to contact us.</p>
            <p style="font-size:16px; line-height:1.5;">Best regards,<br>The Mwambo Accounts Team</p>
        ';

        try {
            $this->mail->clearAddresses();
            $this->mail->clearAttachments();
            $this->mail->addAddress($to_email, $to_name);
            $this->mail->Subject = 'Invoice ' . $invoice_number . ' from Mwambo Accounts';
            $this->mail->Body = $this->getEmailTemplate($html, 'Invoice ' . $invoice_number);

            // Add PDF attachment
            if (file_exists($pdf_path)) {
                $this->mail->addAttachment($pdf_path, 'invoice_' . $invoice_number . '.pdf');
            }

            $this->mail->send();
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Sent');

            return ['success' => true, 'message' => 'Invoice email sent successfully'];
        } catch (Exception $e) {
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Failed', $this->mail->ErrorInfo);
            return ['success' => false, 'message' => 'Email could not be sent: ' . $this->mail->ErrorInfo];
        }
    }

    /**
     * Send quotation email with PDF
     */
    public function sendQuotation($to_email, $to_name, $quotation_number, $pdf_path)
    {
        $html = '
            <h2 style="color:#0f1c32; margin-top:0;">Quotation #' . $quotation_number . '</h2>
            <p style="font-size:16px; line-height:1.5;">Dear ' . $to_name . ',</p>
            <p style="font-size:16px; line-height:1.5;">Please find attached our quotation <strong>#' . $quotation_number . '</strong> for your review.</p>
            <div style="background-color:#f8f9fa; border-left:4px solid #4dabf7; padding:15px; margin:20px 0;">
                <p style="margin:5px 0; font-size:14px;"><strong>Quotation Number:</strong> ' . $quotation_number . '</p>
                <p style="margin:5px 0; font-size:14px;"><strong>Valid Until:</strong> ' . date('d/m/Y', strtotime('+30 days')) . '</p>
            </div>
            <p style="font-size:16px; line-height:1.5;">This quotation is valid for 30 days from the date of issue. Should you have any questions or need clarification, please don\'t hesitate to contact us.</p>
            <p style="font-size:16px; line-height:1.5;">To accept this quotation, please log in to your account or contact our sales team.</p>
            <p style="font-size:16px; line-height:1.5;">Best regards,<br>The Mwambo Accounts Team</p>
        ';

        try {
            $this->mail->clearAddresses();
            $this->mail->clearAttachments();
            $this->mail->addAddress($to_email, $to_name);
            $this->mail->Subject = 'Quotation ' . $quotation_number . ' from Mwambo Accounts';
            $this->mail->Body = $this->getEmailTemplate($html, 'Quotation ' . $quotation_number);

            if (file_exists($pdf_path)) {
                $this->mail->addAttachment($pdf_path, 'quotation_' . $quotation_number . '.pdf');
            }

            $this->mail->send();
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Sent');

            return ['success' => true, 'message' => 'Quotation email sent successfully'];
        } catch (Exception $e) {
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Failed', $this->mail->ErrorInfo);
            return ['success' => false, 'message' => 'Email could not be sent: ' . $this->mail->ErrorInfo];
        }
    }

    /**
     * Send payslip email with PDF
     */
    public function sendPayslip($to_email, $to_name, $employee_name, $period, $pdf_path)
    {
        $html = '
            <h2 style="color:#0f1c32; margin-top:0;">Your Payslip for ' . $period . '</h2>
            <p style="font-size:16px; line-height:1.5;">Dear ' . $employee_name . ',</p>
            <p style="font-size:16px; line-height:1.5;">Your payslip for the period <strong>' . $period . '</strong> is attached to this email.</p>
            <div style="background-color:#f8f9fa; border-left:4px solid #4dabf7; padding:15px; margin:20px 0;">
                <p style="margin:5px 0; font-size:14px;"><strong>Employee:</strong> ' . $employee_name . '</p>
                <p style="margin:5px 0; font-size:14px;"><strong>Period:</strong> ' . $period . '</p>
            </div>
            <p style="font-size:16px; line-height:1.5;">Please find attached your payslip for the above period. This document is confidential and should only be accessed by you.</p>
            <p style="font-size:14px; color:#666; font-style:italic;">Note: If you have any questions about your payslip, please contact the HR department.</p>
            <p style="font-size:16px; line-height:1.5;">Best regards,<br>The Payroll Team</p>
        ';

        try {
            $this->mail->clearAddresses();
            $this->mail->clearAttachments();
            $this->mail->addAddress($to_email, $to_name);
            $this->mail->Subject = 'Your Payslip for ' . $period . ' - Mwambo Accounts';
            $this->mail->Body = $this->getEmailTemplate($html, 'Payslip ' . $period);

            if (file_exists($pdf_path)) {
                $this->mail->addAttachment($pdf_path, 'payslip_' . $period . '.pdf');
            }

            $this->mail->send();
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Sent');

            return ['success' => true, 'message' => 'Payslip email sent successfully'];
        } catch (Exception $e) {
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Failed', $this->mail->ErrorInfo);
            return ['success' => false, 'message' => 'Email could not be sent: ' . $this->mail->ErrorInfo];
        }
    }

    /**
     * Send password reset email
     */
    public function sendPasswordReset($to_email, $to_name, $reset_link)
    {
        $html = '
            <h2 style="color:#0f1c32; margin-top:0;">Reset Your Password</h2>
            <p style="font-size:16px; line-height:1.5;">Dear ' . $to_name . ',</p>
            <p style="font-size:16px; line-height:1.5;">We received a request to reset your password for your Mwambo Accounts account.</p>
            <table width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td align="center" style="padding:20px;">
                        <a href="' . $reset_link . '" style="background-color:#4dabf7; color:#ffffff; padding:12px 30px; text-decoration:none; border-radius:5px; font-weight:bold; display:inline-block;">Reset Password</a>
                    </td>
                </tr>
            </table>
            <div style="background-color:#fff3cd; border:1px solid #ffeeba; color:#856404; padding:15px; border-radius:4px; margin:20px 0;">
                <p style="margin:0; font-size:14px;"><strong>⚠️ Important:</strong> This password reset link will expire in 1 hour.</p>
            </div>
            <p style="font-size:16px; line-height:1.5;">If you did not request a password reset, please ignore this email or contact support if you have concerns.</p>
            <p style="font-size:16px; line-height:1.5;">Best regards,<br>The Mwambo Accounts Team</p>
        ';

        return $this->send($to_email, $to_name, 'Reset Your Mwambo Accounts Password', $html);
    }

    /**
     * Send welcome email to new employee
     */
    public function sendWelcomeEmployee($to_email, $employee_name, $username, $temp_password)
    {
        $login_link = BASE_URL . 'login.php';
        $html = '
            <h2 style="color:#0f1c32; margin-top:0;">Welcome to Mwambo Accounts!</h2>
            <p style="font-size:16px; line-height:1.5;">Dear ' . $employee_name . ',</p>
            <p style="font-size:16px; line-height:1.5;">Your employee account has been created in the Mwambo Accounts system.</p>
            <div style="background-color:#f8f9fa; border:2px dashed #4dabf7; padding:20px; margin:20px 0; border-radius:5px;">
                <p style="margin:5px 0;"><strong>Username:</strong> ' . $username . '</p>
                <p style="margin:5px 0;"><strong>Temporary Password:</strong> ' . $temp_password . '</p>
            </div>
            <p style="font-size:16px; line-height:1.5;">Please log in using the credentials above at:</p>
            <table width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td align="center" style="padding:10px;">
                        <a href="' . $login_link . '" style="background-color:#4dabf7; color:#ffffff; padding:10px 25px; text-decoration:none; border-radius:5px;">Go to Login Page</a>
                    </td>
                </tr>
            </table>
            <div style="background-color:#f8f9fa; border-left:4px solid #ffc107; padding:15px; margin:20px 0;">
                <p style="margin:0; font-size:14px;"><strong>📝 Note:</strong> You will be required to change your password on first login for security purposes.</p>
            </div>
            <p style="font-size:16px; line-height:1.5;">Welcome aboard! We\'re excited to have you.</p>
            <p style="font-size:16px; line-height:1.5;">Best regards,<br>The HR Team</p>
        ';

        return $this->send($to_email, $employee_name, 'Welcome to Mwambo Accounts - Your Account Details', $html);
    }

    /**
     * Send leave approval notification
     */
    public function sendLeaveNotification($to_email, $employee_name, $leave_type, $status, $dates)
    {
        $status_colors = [
            'Approved' => '#28a745',
            'Rejected' => '#dc3545',
            'Pending' => '#ffc107'
        ];
        $color = $status_colors[$status] ?? '#4dabf7';

        $html = '
            <h2 style="color:#0f1c32; margin-top:0;">Leave Request ' . $status . '</h2>
            <p style="font-size:16px; line-height:1.5;">Dear ' . $employee_name . ',</p>
            <p style="font-size:16px; line-height:1.5;">Your leave request has been <strong style="color:' . $color . ';">' . strtoupper($status) . '</strong>.</p>
            <div style="background-color:#f8f9fa; border-left:4px solid ' . $color . '; padding:15px; margin:20px 0;">
                <p style="margin:5px 0;"><strong>Leave Type:</strong> ' . $leave_type . '</p>
                <p style="margin:5px 0;"><strong>Dates:</strong> ' . $dates . '</p>
                <p style="margin:5px 0;"><strong>Status:</strong> <span style="color:' . $color . ';">' . $status . '</span></p>
            </div>
            <p style="font-size:16px; line-height:1.5;">You can view the details of your leave request by logging into the employee portal.</p>
            <p style="font-size:16px; line-height:1.5;">Best regards,<br>The HR Team</p>
        ';

        return $this->send($to_email, $employee_name, 'Leave Request ' . $status . ' - Mwambo Accounts', $html);
    }

    /**
     * Send payment receipt
     */
    public function sendPaymentReceipt($to_email, $to_name, $payment_number, $amount, $pdf_path)
    {
        $html = '
            <h2 style="color:#0f1c32; margin-top:0;">Payment Receipt</h2>
            <p style="font-size:16px; line-height:1.5;">Dear ' . $to_name . ',</p>
            <p style="font-size:16px; line-height:1.5;">Thank you for your payment. Your receipt is attached to this email.</p>
            <div style="background-color:#f8f9fa; border-left:4px solid #28a745; padding:15px; margin:20px 0;">
                <p style="margin:5px 0;"><strong>Receipt Number:</strong> ' . $payment_number . '</p>
                <p style="margin:5px 0;"><strong>Amount Paid:</strong> ' . $amount . '</p>
                <p style="margin:5px 0;"><strong>Date:</strong> ' . date('d/m/Y') . '</p>
            </div>
            <p style="font-size:16px; line-height:1.5;">Please find attached your official receipt for this payment. Keep this for your records.</p>
            <p style="font-size:16px; line-height:1.5;">Thank you for your business!</p>
            <p style="font-size:16px; line-height:1.5;">Best regards,<br>The Mwambo Accounts Team</p>
        ';

        try {
            $this->mail->clearAddresses();
            $this->mail->clearAttachments();
            $this->mail->addAddress($to_email, $to_name);
            $this->mail->Subject = 'Payment Receipt ' . $payment_number . ' from Mwambo Accounts';
            $this->mail->Body = $this->getEmailTemplate($html, 'Payment Receipt');

            if (file_exists($pdf_path)) {
                $this->mail->addAttachment($pdf_path, 'receipt_' . $payment_number . '.pdf');
            }

            $this->mail->send();
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Sent');

            return ['success' => true, 'message' => 'Payment receipt email sent successfully'];
        } catch (Exception $e) {
            $this->logEmail($to_email, $to_name, $this->mail->Subject, $html, 'Failed', $this->mail->ErrorInfo);
            return ['success' => false, 'message' => 'Email could not be sent: ' . $this->mail->ErrorInfo];
        }
    }
}