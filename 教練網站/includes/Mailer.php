<?php
require_once __DIR__ . '/SmtpMailer.php';

class Mailer {
    private $pdo;

    public function __construct($pdo) {
        $this->pdo = $pdo;
    }

    public function send($to, $subject, $body) {
        $site_name = defined('SITE_NAME') ? SITE_NAME : '風行網球';

        // 美化郵件樣板
        $htmlContent = SmtpMailer::wrapHtml($body, $site_name);

        // 嘗試使用 SMTP 發送
        $mailer = SmtpMailer::fromConfig();
        if ($mailer) {
            $result = $mailer->send($to, $subject, $htmlContent);
            if (!$result) {
                error_log("Mailer::send SMTP 失敗: " . implode(' | ', $mailer->getLog()));
            }
            return $result;
        }

        // SMTP 未設定，回退到 PHP mail()
        error_log("Mailer::send 警告: SMTP 未設定，使用 PHP mail()（可能無法送達）");
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type:text/html;charset=UTF-8\r\n";
        $headers .= "From: {$site_name} <noreply@tennis.com>\r\n";
        return mail($to, $subject, $htmlContent, $headers);
    }
}
?>

