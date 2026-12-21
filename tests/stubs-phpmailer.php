<?php
/**
 * Minimal PHPMailer\PHPMailer\PHPMailer and SMTP stubs for standalone tests.
 *
 * @package PMProSMTP
 */

namespace PHPMailer\PHPMailer;

if ( ! class_exists( __NAMESPACE__ . '\SMTP' ) ) {
	class SMTP {
		public $Timelimit = 300;
	}
}

if ( ! class_exists( __NAMESPACE__ . '\PHPMailer' ) ) {
	class PHPMailer {
		const ENCRYPTION_STARTTLS = 'tls';
		const ENCRYPTION_SMTPS    = 'ssl';

		public $Mailer      = 'mail';
		public $Host        = 'localhost';
		public $Port        = 25;
		public $SMTPAuth    = false;
		public $SMTPSecure  = '';
		public $SMTPAutoTLS = true;
		public $Username    = '';
		public $Password    = '';
		public $Timeout     = 300;
		public $From        = '';
		public $FromName    = '';
		public $Subject     = '';
		public $Body        = '';
		public $AltBody     = '';

		protected $smtp;

		public function __construct( $exceptions = null ) {
			$this->smtp = new SMTP();
		}

		public function isSMTP() {
			$this->Mailer = 'smtp';
		}

		public function getSMTPInstance() {
			return $this->smtp;
		}

		public function setFrom( $address, $name = '', $auto = true ) {
			$this->From     = $address;
			$this->FromName = $name;
			return true;
		}
	}
}
