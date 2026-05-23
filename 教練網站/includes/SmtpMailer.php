<?php
/**
 * 輕量 SMTP 郵件發送類別
 * 支援 Gmail SMTP / TLS 認證
 * 不需要 Composer 或 PHPMailer
 */
class SmtpMailer {
    private $host;
    private $port;
    private $username;
    private $password;
    private $from_email;
    private $from_name;
    private $encryption; // 'tls' or 'ssl'
    private $debug = false;
    private $log = [];
    private $timeout = 30;
    private $socket;

    /**
     * @param string $host SMTP 主機 (如 smtp.gmail.com)
     * @param int $port SMTP 埠 (587 for TLS, 465 for SSL)
     * @param string $username SMTP 帳號
     * @param string $password SMTP 密碼（Gmail 需使用應用程式密碼）
     * @param string $from_email 寄件人 Email
     * @param string $from_name 寄件人名稱
     * @param string $encryption 加密方式 'tls' 或 'ssl'
     */
    public function __construct($host, $port, $username, $password, $from_email = '', $from_name = '') {
        $this->host = $host;
        $this->port = intval($port);
        $this->username = $username;
        $this->password = $password;
        $this->from_email = $from_email ?: $username;
        $this->from_name = $from_name ?: '風行網球';
        $this->encryption = ($this->port == 465) ? 'ssl' : 'tls';
    }

    /**
     * 從 smtp_config.php 設定檔建立實例
     */
    public static function fromConfig() {
        $configFile = __DIR__ . '/../smtp_config.php';
        if (!file_exists($configFile)) {
            error_log("SmtpMailer: smtp_config.php 不存在");
            return null;
        }

        if (!defined('SMTP_HOST')) {
            require_once $configFile;
        }

        $host = defined('SMTP_HOST') ? SMTP_HOST : '';
        if (empty($host)) {
            return null;
        }

        return new self(
            $host,
            defined('SMTP_PORT') ? SMTP_PORT : 587,
            defined('SMTP_USER') ? SMTP_USER : '',
            defined('SMTP_PASS') ? SMTP_PASS : '',
            defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : '',
            defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : '風行網球'
        );
    }

    public function setDebug($debug) {
        $this->debug = $debug;
    }

    public function getLog() {
        return $this->log;
    }

    /**
     * 發送 HTML 郵件
     * @param string $to 收件人
     * @param string $subject 主旨
     * @param string $htmlBody HTML 內容
     * @return bool
     */
    public function send($to, $subject, $htmlBody) {
        try {
            $this->log = [];
            
            // 建立連線
            if (!$this->connect()) {
                return false;
            }

            // EHLO
            if (!$this->ehlo()) {
                $this->close();
                return false;
            }

            // STARTTLS (for port 587)
            if ($this->encryption === 'tls') {
                if (!$this->startTLS()) {
                    $this->close();
                    return false;
                }
                // 再次 EHLO
                if (!$this->ehlo()) {
                    $this->close();
                    return false;
                }
            }

            // 認證
            if (!$this->authenticate()) {
                $this->close();
                return false;
            }

            // 寄件人
            if (!$this->mailFrom($this->from_email)) {
                $this->close();
                return false;
            }

            // 收件人
            if (!$this->rcptTo($to)) {
                $this->close();
                return false;
            }

            // 郵件內容
            if (!$this->data($to, $subject, $htmlBody)) {
                $this->close();
                return false;
            }

            // QUIT
            $this->quit();
            $this->close();

            $this->addLog("郵件發送成功: $to");
            return true;

        } catch (Exception $e) {
            $this->addLog("發送異常: " . $e->getMessage());
            error_log("SmtpMailer Exception: " . $e->getMessage());
            $this->close();
            return false;
        }
    }

    private function connect() {
        $host = $this->host;
        
        // SSL 直連
        if ($this->encryption === 'ssl') {
            $host = 'ssl://' . $host;
        }

        $this->addLog("連線到 {$host}:{$this->port}...");
        
        $errno = 0;
        $errstr = '';
        $this->socket = @fsockopen($host, $this->port, $errno, $errstr, $this->timeout);
        
        if (!$this->socket) {
            $this->addLog("連線失敗: [$errno] $errstr");
            return false;
        }

        stream_set_timeout($this->socket, $this->timeout);
        $response = $this->getResponse();
        
        if (substr($response, 0, 3) !== '220') {
            $this->addLog("伺服器拒絕連線: $response");
            return false;
        }

        $this->addLog("已連線");
        return true;
    }

    private function ehlo() {
        $hostname = gethostname() ?: 'localhost';
        return $this->sendCommand("EHLO $hostname", '250');
    }

    private function startTLS() {
        $result = $this->sendCommand("STARTTLS", '220');
        if (!$result) {
            return false;
        }

        // 允許自簽或不受信任的憑證（共享主機常見）
        stream_context_set_option($this->socket, 'ssl', 'verify_peer', false);
        stream_context_set_option($this->socket, 'ssl', 'verify_peer_name', false);
        stream_context_set_option($this->socket, 'ssl', 'allow_self_signed', true);

        // 嘗試多種 TLS 版本
        $methods = [
            STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT,
            STREAM_CRYPTO_METHOD_TLS_CLIENT,
            STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT,
            STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT,
        ];

        foreach ($methods as $method) {
            $crypto = @stream_socket_enable_crypto($this->socket, true, $method);
            if ($crypto) {
                $this->addLog("TLS 已啟動");
                return true;
            }
        }

        $this->addLog("TLS 加密啟動失敗（所有 TLS 版本均失敗）");
        return false;
    }

    private function authenticate() {
        $result = $this->sendCommand("AUTH LOGIN", '334');
        if (!$result) return false;

        $result = $this->sendCommand(base64_encode($this->username), '334');
        if (!$result) return false;

        $result = $this->sendCommand(base64_encode($this->password), '235');
        if (!$result) {
            $this->addLog("認證失敗（請確認帳號密碼，Gmail 需使用應用程式密碼）");
            return false;
        }

        $this->addLog("認證成功");
        return true;
    }

    private function mailFrom($from) {
        return $this->sendCommand("MAIL FROM:<$from>", '250');
    }

    private function rcptTo($to) {
        return $this->sendCommand("RCPT TO:<$to>", '250');
    }

    private function data($to, $subject, $htmlBody) {
        $result = $this->sendCommand("DATA", '354');
        if (!$result) return false;

        // 構建郵件標頭與內容
        $boundary = md5(uniqid(time()));
        
        $message = "Date: " . date('r') . "\r\n";
        $message .= "From: =?UTF-8?B?" . base64_encode($this->from_name) . "?= <{$this->from_email}>\r\n";
        $message .= "To: <$to>\r\n";
        $message .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
        $message .= "MIME-Version: 1.0\r\n";
        $message .= "Content-Type: text/html; charset=UTF-8\r\n";
        $message .= "Content-Transfer-Encoding: base64\r\n";
        $message .= "\r\n";
        $message .= chunk_split(base64_encode($htmlBody));
        $message .= "\r\n.\r\n";

        return $this->sendCommand($message, '250', false);
    }

    private function quit() {
        $this->sendCommand("QUIT", '221');
    }

    private function sendCommand($command, $expectedCode, $logCommand = true) {
        if ($logCommand && $this->debug) {
            // 隱藏密碼
            $logCmd = $command;
            if (strpos($command, base64_encode($this->password)) !== false) {
                $logCmd = '***HIDDEN***';
            }
            $this->addLog("C: $logCmd");
        }

        fwrite($this->socket, $command . "\r\n");
        $response = $this->getResponse();

        if ($this->debug) {
            $this->addLog("S: $response");
        }

        if (substr($response, 0, 3) !== $expectedCode) {
            $this->addLog("預期 $expectedCode，收到: $response");
            return false;
        }

        return true;
    }

    private function getResponse() {
        $response = '';
        while ($line = fgets($this->socket, 512)) {
            $response .= $line;
            // 如果第4個字元是空格，表示是最後一行
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return trim($response);
    }

    private function close() {
        if ($this->socket && is_resource($this->socket)) {
            fclose($this->socket);
        }
        $this->socket = null;
    }

    private function addLog($msg) {
        $this->log[] = date('H:i:s') . " $msg";
        if ($this->debug) {
            error_log("SmtpMailer: $msg");
        }
    }

    /**
     * 包裝 HTML 內容為美觀的郵件樣板
     */
    public static function wrapHtml($body, $siteName = '風行網球') {
        return "
        <div style='background-color: #f4f7f6; padding: 20px; font-family: sans-serif;'>
            <div style='max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.05);'>
                <h2 style='color: #0f2638; border-bottom: 2px solid #ff6b35; padding-bottom: 10px;'>{$siteName}</h2>
                <div style='font-size: 16px; color: #333; line-height: 1.8;'>
                    {$body}
                </div>
                <div style='margin-top: 30px; font-size: 12px; color: #999; text-align: center;'>
                    此為系統自動發送，請勿直接回覆。
                </div>
            </div>
        </div>";
    }
}
