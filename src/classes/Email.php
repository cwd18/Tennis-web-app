<?php

namespace TennisApp;

class Email
{
    private $phpmailer;
    private $email_config;
    private ?int $exceptionSeriesId;

    public function __construct($email_config, ?int $exceptionSeriesId = null)
    {
        $this->phpmailer = new \PHPMailer\PHPMailer\PHPMailer(true);
        $this->phpmailer->isSMTP();    // Use SMTP
        $this->phpmailer->SMTPAuth   = true; // Authentication on
        $this->phpmailer->CharSet    = 'UTF-8'; // Character encoding
        $this->phpmailer->isHTML(true); // Set as HTML email
        $this->email_config = $email_config;
        $this->exceptionSeriesId = $exceptionSeriesId;
    }

    private function setSmtp($config)
    {
        $this->phpmailer->Host = $this->email_config[$config]['server']; // Server address
        $this->phpmailer->SMTPSecure = $this->email_config[$config]['security']; // Type of security
        $this->phpmailer->Port = $this->email_config[$config]['port'];
        $this->phpmailer->Username = $this->email_config[$config]['username'];
        $this->phpmailer->Password = $this->email_config[$config]['password'];
        $this->phpmailer->SMTPDebug = $this->email_config[$config]['debug']; // Debug method
        $this->phpmailer->setFrom($this->phpmailer->Username, $config === 'tennisfixtures42' ? 'Tennis Fixtures' : '');
        $this->phpmailer->Sender = $this->phpmailer->Username;
    }

    public function sendEmail($replyTo, $to, $subject, $message, $altmessage, $cc = '', ?int $seriesId = null): bool
    {
        if ($seriesId !== null && $seriesId === $this->exceptionSeriesId
            && $replyTo === 'charles.davies18@gmail.com') {
            $config = 'charles.davies18';
        } else {
            $config = 'tennisfixtures42';
        }
        $this->phpmailer->clearAllRecipients();
        $this->phpmailer->clearReplyTos();
        try {
            $this->setSmtp($config);
            $this->phpmailer->addReplyTo($replyTo);
            $this->phpmailer->addAddress($to);
            if ($cc != '') {
                $this->phpmailer->addCC($cc);
            }
            $this->phpmailer->Subject = $subject;
            $this->phpmailer->Body = $message;  // HTML body
            $this->phpmailer->AltBody = $altmessage; // Plain text body
            $this->phpmailer->send();
            return true;
        } finally {
            $this->phpmailer->clearAllRecipients();
            $this->phpmailer->clearReplyTos();
        }
    }
}
