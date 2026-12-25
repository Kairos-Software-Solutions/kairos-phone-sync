<?php
/*
 * Our settings, in place of src/config.php and the config.php of each backend. See the README.
 * Servers come from the environment. Nothing here can turn off a certificate check.
 */

require __DIR__ . '/RequestLog.php';

$fromEnvironment = static function ($name, $default = null) {
    $value = getenv($name);
    if ($value === false || $value === '') {
        if ($default === null) {
            throw new RuntimeException("$name is not set");
        }
        return $default;
    }
    return $value;
};

define('TIMEZONE', $fromEnvironment('TIME_ZONE', 'UTC'));
define('BASE_PATH', '/app/');
define('SCRIPT_TIMEOUT', 0);
define('USE_CUSTOM_REMOTE_IP_HEADER', $fromEnvironment('CLIENT_ADDRESS_HEADER', '') ?: false);
define('CERTIFICATE_OWNER_PARAMETER', 'SSL_CLIENT_S_DN_CN');
define('USE_FULLEMAIL_FOR_LOGIN', true);

// What each phone already has. Clear it after restoring the calendar from a backup.
define('STATE_MACHINE', 'FILE');
define('STATE_DIR', '/state/');
define('IPC_PROVIDER', 'IpcSharedMemoryProvider');

// One line for each request, and never what was in it.
define('LOGBACKEND', 'RequestLog');
define('LOGLEVEL', LOGLEVEL_INFO);
define('LOGAUTHFAIL', false);
define('LOGUSERLEVEL', LOGLEVEL_OFF);
$specialLogUsers = array();

// No rules for people's phones, and so no erasing them either.
define('PROVISIONING', false);
define('LOOSE_PROVISIONING', false);
define('PROVISIONING_POLICYFILE', 'policies.ini');

define('SYNC_CONFLICT_DEFAULT', SYNC_CONFLICT_OVERWRITE_PIM);
define('SYNC_FILTERTIME_MAX', SYNC_FILTERTYPE_ALL);
define('FILEAS_ORDER', SYNC_FILEAS_LASTFIRST);
define('SYNC_MAX_ITEMS', 512);
define('UNSET_UNDEFINED_PROPERTIES', false);
define('SYNC_CONTACTS_MAXPICTURESIZE', 5242880);
define('ALLOW_WEBSERVICE_USERS_ACCESS', false);
define('USE_PARTIAL_FOLDERSYNC', false);

// How long a phone may wait for news. 28 minutes is the longest that was tested, and the longest
// that Android asks for. The calendar is looked at every 30 seconds; mail arrives by itself.
define('PING_INTERVAL', 30);
define('PING_LOWER_BOUND_LIFETIME', false);
define('PING_HIGHER_BOUND_LIFETIME', 1680);
define('SYNC_TIMEOUT_MEDIUM_DEVICETYPES', 'SAMSUNGGTI');
define('SYNC_TIMEOUT_LONG_DEVICETYPES', 'iPod, iPad, iPhone, WP, WindowsOutlook, WindowsMail');
define('RETRY_AFTER_DELAY', 300);
define('EXPORT_RETRY_BACKOFF', 3);

define('SEARCH_PROVIDER', '');
define('SEARCH_WAIT', 10);
define('SEARCH_MAXRESULTS', 10);
define('ICONV_OPTION', '');
define('DAV_SSL_VERIFY', DAV_SSL_VERIFY_AUTO);
$additionalFolders = array();
foreach (array('GAB', 'RECEIVEFLAGS', 'SENDFLAGS', 'OOF', 'OOFTIMES', 'NOTES', 'SHAREDFOLDER', 'SENDAS', 'SECONDARYCONTACTS', 'SIGNATURES', 'RECEIPTS', 'IMPERSONATE') as $capability) {
    define("KOE_CAPABILITY_$capability", false);
}
define('KOE_GAB_STORE', '');
define('KOE_GAB_FOLDERID', '');
define('KOE_GAB_NAME', '');

define('BACKEND_PROVIDER', 'BackendCombined');

// Mail. The name has to be the one on the mail server's certificate.
define('IMAP_SERVER', $fromEnvironment('MAIL_SERVER'));
define('IMAP_PORT', (int) $fromEnvironment('MAIL_READ_PORT', '993'));
define('IMAP_OPTIONS', '/ssl/norsh');
define('IMAP_AUTOSEEN_ON_DELETE', false);
define('IMAP_USE_IDLE', true);
define('IMAP_RATELIMIT_BACKOFF', false);
define('IMAP_FOLDER_CONFIGURED', true);
define('IMAP_FOLDER_PREFIX', '');
define('IMAP_FOLDER_PREFIX_IN_INBOX', false);
define('IMAP_FOLDER_INBOX', 'INBOX');
define('IMAP_FOLDER_SENT', 'Sent');
define('IMAP_FOLDER_DRAFT', 'Drafts');
define('IMAP_FOLDER_TRASH', 'Trash');
define('IMAP_FOLDER_SPAM', 'Junk');
define('IMAP_FOLDER_ARCHIVE', 'Archive');
define('IMAP_INLINE_FORWARD', true);
define('IMAP_SMIME_ENCRYPTED_FULL_MESSAGE', false);
define('IMAP_EXCLUDED_FOLDERS', '');
define('IMAP_DEFAULTFROM', '');
define('IMAP_SMTP_METHOD', 'smtp');
$GLOBALS['imap_smtp_params'] = array(
    'host' => 'ssl://' . IMAP_SERVER,
    'port' => (int) $fromEnvironment('MAIL_SEND_PORT', '465'),
    'auth' => true,
    'username' => 'imap_username',
    'password' => 'imap_password',
);
define('MAIL_MIMEPART_CRLF', "\r\n");
define('SYSTEM_MIME_TYPES_MAPPING', '/etc/mime.types');
define('IMAP_SEARCH_CHARSET', 'UTF-8');
define('IMAP_RECEIVED', false);

// Calendar.
$calendar = parse_url($fromEnvironment('CALENDAR_SERVER'));
define('CALDAV_PROTOCOL', $calendar['scheme']);
define('CALDAV_SERVER', $calendar['host']);
define('CALDAV_PORT', (string) ($calendar['port'] ?? ($calendar['scheme'] === 'https' ? 443 : 80)));
define('CALDAV_PATH', rtrim($calendar['path'] ?? '', '/') . '/%u/');
define('CALDAV_PERSONAL', $fromEnvironment('CALENDAR_NAME', 'default'));
// Only that one. What a phone makes always goes there, and Apple Calendar adds an empty to-do list beside it.
define('CALDAV_PATH_INCLUDE', '*/' . CALDAV_PERSONAL . '/');
define('CALDAV_SUPPORTS_SYNC', true);
define('CALDAV_MAX_SYNC_PERIOD', 2147483647);
define('CALDAV_TASKS', false);

class BackendCombinedConfig {
    public static function GetBackendCombinedConfig() {
        // Everything is mail unless it is a calendar. There is nowhere to keep contacts, tasks or notes.
        // The calendar comes first because the password is checked in this order, and the calendar
        // server is what slows down guessing.
        $folders = array_fill_keys(array(
            SYNC_FOLDER_TYPE_APPOINTMENT, SYNC_FOLDER_TYPE_USER_APPOINTMENT, SYNC_FOLDER_TYPE_TASK, SYNC_FOLDER_TYPE_USER_TASK,
            SYNC_FOLDER_TYPE_NOTE, SYNC_FOLDER_TYPE_USER_NOTE, SYNC_FOLDER_TYPE_JOURNAL, SYNC_FOLDER_TYPE_USER_JOURNAL,
        ), 'c') + array_fill_keys(array(
            SYNC_FOLDER_TYPE_INBOX, SYNC_FOLDER_TYPE_DRAFTS, SYNC_FOLDER_TYPE_WASTEBASKET, SYNC_FOLDER_TYPE_SENTMAIL,
            SYNC_FOLDER_TYPE_OUTBOX, SYNC_FOLDER_TYPE_OTHER, SYNC_FOLDER_TYPE_USER_MAIL, SYNC_FOLDER_TYPE_UNKNOWN,
            SYNC_FOLDER_TYPE_CONTACT, SYNC_FOLDER_TYPE_USER_CONTACT,
        ), 'm');

        return array(
            'backends' => array('c' => array('name' => 'BackendCalDAV'), 'm' => array('name' => 'BackendIMAP')),
            'delimiter' => '/',
            'folderbackend' => $folders,
            'rootcreatefolderbackend' => 'm',
        );
    }
}
