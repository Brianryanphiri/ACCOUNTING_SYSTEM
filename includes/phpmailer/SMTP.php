<?php
/**
 * PHPMailer RFC821 SMTP email transport class.
 * PHP Version 5.5.
 *
 * @see https://github.com/PHPMailer/PHPMailer/ The PHPMailer GitHub project
 */

namespace PHPMailer\PHPMailer;

/**
 * SMTP - RFC821 SMTP class.
 *
 * @author Chris Ryan
 * @author Marcus Bointon <phpmailer@synchromedia.co.uk>
 */
class SMTP
{
    /**
     * The PHPMailer SMTP version number.
     */
    const VERSION = '6.8.0';

    /**
     * SMTP line break constant.
     */
    const LE = "\r\n";

    /**
     * The SMTP port to use if one is not specified.
     */
    const DEFAULT_PORT = 25;

    /**
     * The maximum line length allowed by RFC 5321 section 4.5.3.1.6,
     * *excluding* a trailing CRLF break.
     *
     * @see https://tools.ietf.org/html/rfc5321#section-4.5.3.1.6
     */
    const MAX_LINE_LENGTH = 998;

    /**
     * The maximum line length allowed for replies in RFC 5321 section 4.5.3.1.5,
     * *including* a trailing CRLF line break.
     *
     * @see https://tools.ietf.org/html/rfc5321#section-4.5.3.1.5
     */
    const MAX_REPLY_LENGTH = 512;

    /**
     * Debug level for no output.
     */
    const DEBUG_OFF = 0;

    /**
     * Debug level to show client -> server messages.
     */
    const DEBUG_CLIENT = 1;

    /**
     * Debug level to show client -> server and server -> client messages.
     */
    const DEBUG_SERVER = 2;

    /**
     * Debug level to show connection status, client -> server and server -> client messages.
     */
    const DEBUG_CONNECTION = 3;

    /**
     * Debug level to show all messages.
     */
    const DEBUG_LOWLEVEL = 4;

    /**
     * Debug output level.
     * Options:
     * * self::DEBUG_OFF (`0`) No debug output, default
     * * self::DEBUG_CLIENT (`1`) Client commands
     * * self::DEBUG_SERVER (`2`) Client commands and server responses
     * * self::DEBUG_CONNECTION (`3`) As DEBUG_SERVER plus connection status
     * * self::DEBUG_LOWLEVEL (`4`) Low-level data output, all messages.
     *
     * @var int
     */
    public $do_debug = self::DEBUG_OFF;

    /**
     * How to handle debug output.
     * Options:
     * * `echo` Output plain-text as-is, appropriate for CLI
     * * `html` Output escaped, line breaks converted to `<br>`, appropriate for browser output
     * * `error_log` Output to error log as configured in php.ini
     * Alternatively, you can provide a callable expecting two params: a message string and the debug level:
     *
     * ```php
     * $smtp->Debugoutput = function($str, $level) {echo "debug level $level; message: $str";};
     * ```
     *
     * Alternatively, you can pass in an instance of a PSR-3 compatible logger, though only `debug`
     * level output is used:
     *
     * ```php
     * $mail->Debugoutput = new myPsr3Logger;
     * ```
     *
     * @var string|callable|\Psr\Log\LoggerInterface
     */
    public $Debugoutput = 'echo';

    /**
     * Whether to use VERP.
     *
     * @see http://en.wikipedia.org/wiki/Variable_envelope_return_path
     * @see http://www.postfix.org/VERP_README.html Info on VERP
     *
     * @var bool
     */
    public $do_verp = false;

    /**
     * The timeout value for connection, in seconds.
     * Default of 5 minutes (300sec) is from RFC2821 section 4.5.3.2.
     * This needs to be quite high to function correctly with hosts using greetdelay as an anti-spam measure.
     *
     * @see http://tools.ietf.org/html/rfc2821#section-4.5.3.2
     *
     * @var int
     */
    public $Timeout = 300;

    /**
     * How long to wait for commands to complete, in seconds.
     * Default of 5 minutes (300sec) is from RFC2821 section 4.5.3.2.
     *
     * @var int
     */
    public $Timelimit = 300;

    /**
     * Patterns to extract an SMTP transaction id from reply to a DATA command.
     * The first capture group in each regex will be used as the ID.
     * MS ESMTP returns the message ID, which may not be correct for internal tracking.
     *
     * @var string[]
     */
    protected $smtp_transaction_id_patterns = [
        'exim' => '/[\d]{3} OK id=(.*)/',
        'sendmail' => '/[\d]{3} 2.0.0 (.*) Message/',
        'postfix' => '/[\d]{3} 2.0.0 Ok: queued as (.*)/',
        'Microsoft_ESMTP' => '/[0-9]{3} 2.[\d].0 (.*)@(?:.*) Queued mail for delivery/',
        'Amazon_SES' => '/[\d]{3} Ok (.*)/',
        'SendGrid' => '/[\d]{3} Ok: queued as (.*)/',
        'CampaignMonitor' => '/[\d]{3} 2.0.0 OK:([a-zA-Z\d]{48})/',
        'Haraka' => '/[\d]{3} Message Queued \((.*)\)/',
        'Mailjet' => '/[\d]{3} OK queued as (.*)/',
    ];

    /**
     * The last transaction ID issued in response to a DATA command,
     * if one was detected.
     *
     * @var string|bool|null
     */
    protected $last_smtp_transaction_id;

    /**
     * The socket for the server connection.
     *
     * @var ?resource
     */
    protected $smtp_conn;

    /**
     * Error information, if any, for the last SMTP command.
     *
     * @var array
     */
    protected $error = [
        'error' => '',
        'detail' => '',
        'smtp_code' => '',
        'smtp_code_ex' => '',
    ];

    /**
     * The reply the server sent to us for HELO.
     * If null, no HELO string has yet been received.
     *
     * @var string|null
     */
    protected $helo_rply;

    /**
     * The set of SMTP extensions sent in reply to EHLO.
     *
     * @var array|null
     */
    protected $server_caps;

    /**
     * The most recent reply received from the server.
     *
     * @var string|null
     */
    protected $last_reply;

    /**
     * Output debugging info via a user-selected method.
     *
     * @param string $str   Debug string to output
     * @param int    $level The debug level of this message; see DEBUG_* constants
     *
     * @see SMTP::$Debugoutput
     * @see SMTP::$do_debug
     */
    protected function edebug($str, $level = 0)
    {
        if ($level > $this->do_debug) {
            return;
        }
        //Is this a PSR-3 logger?
        if ($this->Debugoutput instanceof \Psr\Log\LoggerInterface) {
            $this->Debugoutput->debug($str);

            return;
        }
        //Avoid clash with built-in function names
        if (is_callable($this->Debugoutput) && !in_array($this->Debugoutput, ['error_log', 'html', 'echo'])) {
            call_user_func($this->Debugoutput, $str, $level);

            return;
        }
        switch ($this->Debugoutput) {
            case 'error_log':
                //Don't output, just log
                error_log($str);
                break;
            case 'html':
                //Cleans up output a bit for a better looking, HTML-safe output
                echo gmdate('Y-m-d H:i:s'), ' ', htmlentities(
                    preg_replace('/[\r\n]+/', '', $str),
                    ENT_QUOTES,
                    'UTF-8'
                ), "<br>\n";
                break;
            case 'echo':
            default:
                //Normalize line breaks
                $str = preg_replace('/\r\n|\r/m', "\n", $str);
                echo gmdate('Y-m-d H:i:s'),
                "\t",
                    //Trim trailing space
                trim(
                    //Indent for readability, except for trailing break
                    str_replace(
                        "\n",
                        "\n                   \t                  ",
                        trim($str)
                    )
                ),
                "\n";
        }
    }

    /**
     * Connect to an SMTP server.
     *
     * @param string $host    SMTP server IP or host name
     * @param int    $port    The port number to connect to
     * @param int    $timeout How long to wait for the connection to open
     * @param array  $options An array of options for stream_context_create()
     *
     * @return bool
     */
    public function connect($host, $port = null, $timeout = 30, $options = [])
    {
        //Clear errors to avoid confusion
        $this->setError('');
        //Make sure we are __not__ connected
        if ($this->connected()) {
            //Already connected, generate error
            $this->setError('Already connected to a server');

            return false;
        }
        if (empty($port)) {
            $port = self::DEFAULT_PORT;
        }
        //Connect to the SMTP server
        $this->edebug(
            "Connection: opening to $host:$port, timeout=$timeout, options=" .
            (count($options) > 0 ? var_export($options, true) : 'array()'),
            self::DEBUG_CONNECTION
        );

        $this->smtp_conn = $this->getSMTPConnection($host, $port, $timeout, $options);

        if ($this->smtp_conn === false) {
            //Error info already set inside `getSMTPConnection()`
            return false;
        }

        $this->edebug('Connection: opened', self::DEBUG_CONNECTION);

        //Get any announcement
        $this->last_reply = $this->get_lines();
        $this->edebug('SERVER -> CLIENT: ' . $this->last_reply, self::DEBUG_SERVER);
        $responseCode = (int)substr($this->last_reply, 0, 3);
        if ($responseCode === 220) {
            return true;
        }
        //Anything other than a 220 response means something went wrong
        //RFC 5321 says the server will wait for us to send a QUIT in response to a 554 error
        //https://tools.ietf.org/html/rfc5321#section-3.1
        if ($responseCode === 554) {
            $this->quit();
        }
        $this->edebug('Connection: opening failed', self::DEBUG_CONNECTION);
        $this->setError('Connection failed');

        return false;
    }

    /**
     * Create connection to the SMTP server.
     *
     * @param string $host    SMTP server IP or host name
     * @param int    $port    The port number to connect to
     * @param int    $timeout How long to wait for the connection to open
     * @param array  $options An array of options for stream_context_create()
     *
     * @return false|resource
     */
    protected function getSMTPConnection($host, $port, $timeout, $options = [])
    {
        static $streamok;
        //This is enabled by default since 5.0.0 but some providers disable it
        //Check this once and cache the result
        if (null === $streamok) {
            $streamok = function_exists('stream_socket_client');
        }

        $errno = 0;
        $errstr = '';
        if ($streamok) {
            $socket_context = stream_context_create($options);
            set_error_handler([$this, 'errorHandler']);
            $connection = stream_socket_client(
                $host . ':' . $port,
                $errno,
                $errstr,
                $timeout,
                STREAM_CLIENT_CONNECT,
                $socket_context
            );
        } else {
            //Fall back to fsockopen which should work in more places, but is missing some features
            $this->edebug(
                'Connection: stream_socket_client not available, falling back to fsockopen',
                self::DEBUG_CONNECTION
            );
            set_error_handler([$this, 'errorHandler']);
            $connection = fsockopen(
                $host,
                $port,
                $errno,
                $errstr,
                $timeout
            );
        }
        restore_error_handler();

        //Verify we connected properly
        if (!is_resource($connection)) {
            $this->setError(
                'Failed to connect to server',
                '',
                (string) $errno,
                $errstr
            );
            $this->edebug(
                'SMTP ERROR: ' . $this->error['error']
                . ": $errstr ($errno)",
                self::DEBUG_CLIENT
            );

            return false;
        }

        //SMTP server can take longer to respond, give longer timeout for first read
        //Windows does not have support for this timeout function
        if (strpos(PHP_OS, 'WIN') !== 0) {
            $max = (int)ini_get('max_execution_time');
            //Don't bother if unlimited, or if set_time_limit is disabled
            if (0 !== $max && $timeout > $max && strpos(ini_get('disable_functions'), 'set_time_limit') === false) {
                @set_time_limit($timeout);
            }
            stream_set_timeout($connection, $timeout, 0);
        }

        return $connection;
    }

    /**
     * Initiate a TLS (encrypted) session.
     *
     * @return bool
     */
    public function startTLS()
    {
        if (!$this->connected()) {
            $this->setError('TLS attempt but no connection established');

            return false;
        }

        //Encryption requires the OpenSSL extension in PHP
        if (!extension_loaded('openssl') && !defined('OPENSSL_ALGO_SHA256')) {
            $this->setError('TLS: OpenSSL extension missing');

            return false;
        }

        $this->edebug('TLS: starting TLS negotiation', self::DEBUG_CLIENT);

        $response = $this->sendCommand('STARTTLS', 'STARTTLS', 220);

        $this->edebug('TLS: got response: ' . $this->last_reply, self::DEBUG_CLIENT);

        //Begin encrypted connection
        if (!stream_socket_enable_crypto(
            $this->smtp_conn,
            true,
            STREAM_CRYPTO_METHOD_TLS_CLIENT
        )) {
            $this->setError('TLS: failed to encrypt');

            return false;
        }

        //Send HHLO again
        if (!$this->hello($this->serverHostname())) {
            $this->setError('TLS: unable to send HELO/EHLO after TLS');

            return false;
        }

        return true;
    }

    /**
     * Perform SMTP authentication.
     * Must be run after hello().
     *
     * @param string $username The user name
     * @param string $password The password
     * @param string $authtype The auth type (PLAIN, LOGIN, CRAM-MD5, XOAUTH2)
     * @param OAuth  $OAuth    An optional OAuth instance for XOAUTH2 authentication
     *
     * @return bool True if successfully authenticated
     */
    public function authenticate(
        $username,
        $password,
        $authtype = null,
        $OAuth = null
    ) {
        if (!$this->connected()) {
            $this->setError('Authentication attempt but no connection established');

            return false;
        }

        //If no auth type is specified, try all
        if (null === $authtype) {
            $authtypes = $this->getSupportedAuthTypes();
            foreach ($authtypes as $authtype) {
                if ($this->authenticate($username, $password, $authtype, $OAuth)) {
                    return true;
                }
            }
            $this->setError('Authentication failed: No supported authentication methods found');

            return false;
        }

        $this->edebug('Auth method requested: ' . ($authtype ?: 'UNSPECIFIED'), self::DEBUG_LOWLEVEL);
        $this->edebug(
            'Auth methods available on the server: ' . implode(',', $this->server_caps['AUTH']),
            self::DEBUG_LOWLEVEL
        );

        $method = 'authenticate' . ucfirst($authtype);
        if (method_exists($this, $method)) {
            return $this->{$method}($username, $password, $OAuth);
        }

        $this->setError("Authentication method \"$authtype\" is not supported");

        return false;
    }

    /**
     * Get a list of supported AUTH methods from the EHLO response.
     *
     * @return array
     */
    protected function getSupportedAuthTypes()
    {
        if (empty($this->server_caps['AUTH'])) {
            $this->setError('No AUTH methods supported');

            return [];
        }

        return $this->server_caps['AUTH'];
    }

    /**
     * Authenticate using PLAIN (RFC 4616).
     *
     * @param string $username
     * @param string $password
     *
     * @return bool
     */
    protected function authenticatePLAIN($username, $password)
    {
        if (!$this->server_caps) {
            $this->setError('Authentication: No EHLO response');

            return false;
        }

        if (!in_array('PLAIN', $this->server_caps['AUTH'], true)) {
            $this->setError('PLAIN authentication is not supported');

            return false;
        }

        $this->edebug('Auth: PLAIN', self::DEBUG_CLIENT);

        $code = $this->sendCommand(
            'AUTH PLAIN',
            'AUTH PLAIN ' . base64_encode("\0" . $username . "\0" . $password),
            235
        );

        return $code === 235;
    }

    /**
     * Authenticate using LOGIN (nonstandard).
     *
     * @param string $username
     * @param string $password
     *
     * @return bool
     */
    protected function authenticateLOGIN($username, $password)
    {
        if (!$this->server_caps) {
            $this->setError('Authentication: No EHLO response');

            return false;
        }

        if (!in_array('LOGIN', $this->server_caps['AUTH'], true)) {
            $this->setError('LOGIN authentication is not supported');

            return false;
        }

        $this->edebug('Auth: LOGIN', self::DEBUG_CLIENT);

        $this->sendCommand('AUTH LOGIN', 'AUTH LOGIN', 334);

        if (!$this->sendCommand('Username', base64_encode($username), 334)) {
            return false;
        }

        return $this->sendCommand('Password', base64_encode($password), 235);
    }

    /**
     * Authenticate using CRAM-MD5 (RFC 2195).
     *
     * @param string $username
     * @param string $password
     *
     * @return bool
     */
    protected function authenticateCRAMMD5($username, $password)
    {
        if (!$this->server_caps) {
            $this->setError('Authentication: No EHLO response');

            return false;
        }

        if (!in_array('CRAM-MD5', $this->server_caps['AUTH'], true)) {
            $this->setError('CRAM-MD5 authentication is not supported');

            return false;
        }

        $this->edebug('Auth: CRAM-MD5', self::DEBUG_CLIENT);

        $challenge = $this->sendCommand('AUTH CRAM-MD5', 'AUTH CRAM-MD5', 334);
        if ($challenge !== 334) {
            return false;
        }

        $challenge = base64_decode(substr($challenge, 4));
        $response = $username . ' ' . $this->hmac($challenge, $password);

        return $this->sendCommand('Username', base64_encode($response), 235);
    }

    /**
     * Calculate an HMAC according to RFC 2104.
     *
     * @param string $data The data to hash
     * @param string $key  The key to hash with
     *
     * @return string
     */
    protected function hmac($data, $key)
    {
        return hash_hmac('md5', $data, $key);
    }

    /**
     * Authenticate using XOAUTH2.
     * The OAuth instance must be passed to this method.
     *
     * @param string $username
     * @param string $password
     * @param OAuth  $OAuth
     *
     * @return bool
     */
    protected function authenticateXOAUTH2($username, $password, $OAuth)
    {
        if ($OAuth === null) {
            $this->setError('Authentication: OAuth object required for XOAUTH2');

            return false;
        }

        $oauthRequest = $OAuth->getOauth64();
        if (!$oauthRequest) {
            $this->setError('Authentication: OAuth token request failed');

            return false;
        }

        $this->edebug('Auth: XOAUTH2', self::DEBUG_CLIENT);

        $code = $this->sendCommand('AUTH XOAUTH2', 'AUTH XOAUTH2 ' . $oauthRequest, 235);

        return $code === 235;
    }

    /**
     * Send an SMTP command.
     *
     * @param string $command The full command to send, including any parameters
     *
     * @return string The server's response
     */
    public function command($command)
    {
        $this->send($command);

        return $this->getReply();
    }

    /**
     * Send an SMTP command, with code checking.
     *
     * @param string $command       The command to send
     * @param string $expecting     The expected response code(s)
     * @param int    $expected_code The expected response code
     *
     * @return bool|string True if the expected code was returned, otherwise the response
     */
    protected function sendCommand($command, $expecting, $expected_code)
    {
        $this->send($expecting);
        $this->edebug('CLIENT -> SERVER: ' . $expecting, self::DEBUG_CLIENT);

        $reply = $this->getReply();
        $this->edebug('SERVER -> CLIENT: ' . $reply, self::DEBUG_SERVER);

        //Parse the reply
        $code = (int) substr($reply, 0, 3);
        if ($code !== $expected_code) {
            $this->setError("Command failed: $command - Server replied: $reply", $reply, $code);

            return false;
        }

        return $reply;
    }

    /**
     * Send a command to the server.
     *
     * @param string $command The command to send
     */
    public function send($command)
    {
        if (!fwrite($this->smtp_conn, $command . self::LE)) {
            $this->setError('Failed to write to socket');
            $this->edebug('SMTP ERROR: Failed to write to socket', self::DEBUG_CLIENT);
        }
    }

    /**
     * Get the reply from the server.
     *
     * @return string
     */
    public function getReply()
    {
        $this->last_reply = $this->get_lines();

        return $this->last_reply;
    }

    /**
     * Read the SMTP server's response.
     * Optionally pass previous reply data for multi-line responses.
     *
     * @return string
     */
    protected function get_lines()
    {
        $data = '';
        $endtime = 0;
        //If connection is good, read until we get a 220 or 250 response
        if ($this->smtp_conn) {
            $endtime = time() + $this->Timeout;
            $selR = [$this->smtp_conn];
            $selW = null;
            $error = null;
            while (is_resource($this->smtp_conn) && !feof($this->smtp_conn)) {
                //Must pass vars in here as params are by reference
                if (!stream_select($selR, $selW, $error, $this->Timelimit)) {
                    $this->edebug(
                        'SMTP -> get_lines(): timed-out (' . $this->Timeout . ' sec)',
                        self::DEBUG_LOWLEVEL
                    );
                    break;
                }
                $str = fgets($this->smtp_conn, self::MAX_REPLY_LENGTH);
                $this->edebug('SMTP -> get_lines(): $data is "' . $data . '"', self::DEBUG_LOWLEVEL);
                $this->edebug('SMTP -> get_lines(): $str is "' . $str . '"', self::DEBUG_LOWLEVEL);
                $data .= $str;
                //RFC 2821 says we need to read until we get a CRLF and then the first digit of the next line
                //is the response code. In practice, servers send very long lines, so we need to check
                //the response code within the first 3 digits of each line.
                $parts = explode(' ', $str, 2);
                if (isset($parts[0]) && is_numeric($parts[0]) && $parts[0] >= 200 && $parts[0] < 400) {
                    break;
                }
                //If the server has disconnected, break
                if (!is_resource($this->smtp_conn) || feof($this->smtp_conn)) {
                    break;
                }
                //If we got a timeout, break
                if (time() >= $endtime) {
                    $this->edebug(
                        'SMTP -> get_lines(): timed-out (' . $this->Timeout . ' sec)',
                        self::DEBUG_LOWLEVEL
                    );
                    break;
                }
            }
        }

        return $data;
    }

    /**
     * Send EHLO or HELO, depending on availability.
     *
     * @param string $hello The HELO string
     *
     * @return bool
     */
    public function hello($hello = '')
    {
        if (empty($hello)) {
            $hello = $this->serverHostname();
        }

        if (!$this->sendHello('EHLO', $hello)) {
            if (!$this->sendHello('HELO', $hello)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Send EHLO or HELO.
     *
     * @param string $hello_command The command to send (EHLO or HELO)
     * @param string $hello         The command argument
     *
     * @return bool
     */
    protected function sendHello($hello_command, $hello)
    {
        $this->setError('');
        $response = $this->sendCommand($hello_command, $hello_command . ' ' . $hello, 250);

        if ($response === false) {
            return false;
        }

        $this->helo_rply = $response;

        //Parse server capabilities for EHLO
        if ($hello_command === 'EHLO') {
            $this->parseHelloResponse($response);
        }

        return true;
    }

    /**
     * Parse an EHLO response.
     *
     * @param string $response The EHLO response string
     */
    protected function parseHelloResponse($response)
    {
        $this->server_caps = [];
        $lines = explode("\n", $response);
        foreach ($lines as $line) {
            if (preg_match('/^[0-9]{3}[ -]([A-Z]+)=?(.+)?/i', trim($line), $matches)) {
                $feature = strtoupper($matches[1]);
                $value = isset($matches[2]) ? trim($matches[2]) : '';
                $this->server_caps[$feature] = $value ? explode(' ', $value) : [];
            }
        }
    }

    /**
     * Get the server hostname.
     *
     * @return string
     */
    protected function serverHostname()
    {
        return $_SERVER['SERVER_NAME'] ?? 'localhost.localdomain';
    }

    /**
     * Start or restart an SMTP session.
     *
     * @return bool
     */
    public function reset()
    {
        return $this->sendCommand('RSET', 'RSET', 250) !== false;
    }

    /**
     * Close the socket and clean up the state of the class.
     * Don't use this function without first trying to QUIT.
     *
     * @see quit()
     */
    public function close()
    {
        $this->setError('');
        $this->server_caps = null;
        $this->helo_rply = null;
        if (is_resource($this->smtp_conn)) {
            fclose($this->smtp_conn);
            $this->smtp_conn = null;
        }
    }

    /**
     * Close the socket.
     */
    public function quit()
    {
        $this->sendCommand('QUIT', 'QUIT', 221);
        $this->close();
    }

    /**
     * Get the last error information.
     *
     * @return array
     */
    public function getError()
    {
        return $this->error;
    }

    /**
     * Set SMTP debugging level.
     *
     * @param int $level The debugging level
     *
     * @return SMTP
     */
    public function setDebugLevel($level)
    {
        $this->do_debug = $level;

        return $this;
    }

    /**
     * Set SMTP debug output.
     *
     * @param string|callable|\Psr\Log\LoggerInterface $output
     *
     * @return SMTP
     */
    public function setDebugOutput($output)
    {
        $this->Debugoutput = $output;

        return $this;
    }

    /**
     * Set connection timeout.
     *
     * @param int $timeout The timeout value in seconds
     *
     * @return SMTP
     */
    public function setTimeout($timeout)
    {
        $this->Timeout = $timeout;

        return $this;
    }

    /**
     * Check if the SMTP connection is still alive.
     *
     * @return bool
     */
    public function connected()
    {
        return is_resource($this->smtp_conn) && !feof($this->smtp_conn);
    }

    /**
     * Enable or disable VERP address generation.
     *
     * @param bool $enabled
     */
    public function setVerp($enabled)
    {
        $this->do_verp = $enabled;
    }

    /**
     * Send an SMTP MAIL command.
     * Starts a mail transaction from the email address specified in
     * $from. Returns true if successful or false otherwise. If True,
     * the mail transaction is started and then one or more recipient
     * commands may be called followed by a data command.
     *
     * @param string $from
     *
     * @return bool
     */
    public function mail($from)
    {
        $useVerp = ($this->do_verp ? ' XVERP' : '');

        return $this->sendCommand(
            'MAIL FROM',
            'MAIL FROM:<' . $from . '>' . $useVerp,
            250
        ) !== false;
    }

    /**
     * Send an SMTP RCPT command.
     * Takes one or more arguments (email addresses) and sends the command to the server.
     *
     * @param string $rcpt
     * @param string $dsn
     * @param array  $rcpt_options
     *
     * @return bool
     */
    public function recipient($rcpt, $dsn = '', $rcpt_options = [])
    {
        $rcpt_options_string = '';
        if (!empty($rcpt_options)) {
            $rcpt_options_string = ' ' . implode(' ', $rcpt_options);
        }
        $dsn_string = '';
        if (!empty($dsn)) {
            $dsn_string = ' NOTIFY=' . $dsn;
        }

        return $this->sendCommand(
            'RCPT TO',
            'RCPT TO:<' . $rcpt . '>' . $dsn_string . $rcpt_options_string,
            [250, 251]
        ) !== false;
    }

    /**
     * Send an SMTP DATA command.
     * Issues a data command and sends the message data to the server.
     *
     * @param string $data The message data to send
     *
     * @return bool
     */
    public function data($data)
    {
        //Send the DATA command
        if (!$this->sendCommand('DATA', 'DATA', 354)) {
            return false;
        }

        //The server is ready to accept data!
        $data_lines = explode(self::LE, $data);
        foreach ($data_lines as $line) {
            //If a line contains the CRLF sequence, we need to add an extra one
            if (preg_match('/(?<!\r)\n|\r(?!\n)/', $line)) {
                $line = preg_replace('/(?<!\r)\n|\r(?!\n)/', self::LE, $line);
            }
            //RFC 2821 says that lines should be separated by CRLF, but many servers assume LF only
            if (strlen($line) > self::MAX_LINE_LENGTH) {
                $this->edebug('SMTP: Line too long', self::DEBUG_CLIENT);
            }
            if (!fwrite($this->smtp_conn, $line . self::LE)) {
                $this->setError('Failed to write to socket');
                $this->edebug('SMTP ERROR: Failed to write to socket', self::DEBUG_CLIENT);

                return false;
            }
        }

        //Add a trailing CRLF
        if (!fwrite($this->smtp_conn, self::LE)) {
            $this->setError('Failed to write to socket');
            $this->edebug('SMTP ERROR: Failed to write to socket', self::DEBUG_CLIENT);

            return false;
        }

        $this->setError('');

        //Read the response
        $response = $this->getReply();
        $code = (int) substr($response, 0, 3);
        if ($code !== 250) {
            $this->setError("DATA command failed: Server replied: $response", $response, $code);
            $this->edebug('SMTP ERROR: ' . $this->error['error'], self::DEBUG_CLIENT);

            return false;
        }

        //Extract the transaction ID if present
        $this->last_smtp_transaction_id = $this->parseTransactionId($response);

        return true;
    }

    /**
     * Extract the transaction ID from the response to a DATA command.
     *
     * @param string $response
     *
     * @return string|bool|null
     */
    protected function parseTransactionId($response)
    {
        foreach ($this->smtp_transaction_id_patterns as $pattern) {
            if (preg_match($pattern, $response, $matches)) {
                return $matches[1] ?? false;
            }
        }

        return false;
    }

    /**
     * Get the latest transaction ID.
     *
     * @return string|bool|null
     */
    public function getLastTransactionID()
    {
        return $this->last_smtp_transaction_id;
    }

    /**
     * Set error messages and codes.
     *
     * @param string $message      The error message
     * @param string $detail       Further detail or the full server reply
     * @param string $smtp_code    The SMTP error code
     * @param string $smtp_code_ex The extended SMTP error code
     */
    protected function setError($message, $detail = '', $smtp_code = '', $smtp_code_ex = '')
    {
        $this->error = [
            'error' => $message,
            'detail' => $detail,
            'smtp_code' => $smtp_code,
            'smtp_code_ex' => $smtp_code_ex,
        ];
    }

    /**
     * Error handler for stream_socket_client.
     *
     * @param int    $errno   Error number
     * @param string $errstr  Error string
     */
    protected function errorHandler($errno, $errstr)
    {
        $this->setError('Connection failed', $errstr, (string) $errno);
        $this->edebug(
            'SMTP ERROR: ' . $this->error['error']
            . ": $errstr ($errno)",
            self::DEBUG_CLIENT
        );
    }
}