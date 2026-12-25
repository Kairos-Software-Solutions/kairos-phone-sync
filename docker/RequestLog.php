<?php
/**
 * One JSON line for each request: who, what and how it ended.
 *
 * Messages from the rest of the code can hold email text, event titles and addresses. So for a
 * problem this writes only where in the code it happened, never the message.
 */
class RequestLog extends Log {
    private const LEVELS = array(LOGLEVEL_FATAL => 'fatal', LOGLEVEL_ERROR => 'error', LOGLEVEL_WARN => 'warning');

    protected function Write($loglevel, $message) {
        if ($loglevel === LOGLEVEL_INFO && str_starts_with($message, "cmd='")) {
            $this->line(array(
                'message' => 'phone request',
                'address' => substr((string) Request::GetAuthUser(), 0, 254),
                'device' => substr((string) $this->GetDevid(), 0, 64),
                'command' => Request::GetCommand(),
                'status' => http_response_code(),
                'ms' => (int) round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000),
                'waited_s' => (int) RequestProcessor::GetWaitTime(),
            ));
        }
        elseif (isset(self::LEVELS[$loglevel])) {
            $where = self::where($message);
            // A phone that has to sign in first. The request's own line says 401.
            if ($where === 'AuthenticationRequiredException') {
                return;
            }
            $this->line(array(
                'message' => 'phone problem',
                'level' => self::LEVELS[$loglevel],
                'address' => substr((string) Request::GetAuthUser(), 0, 254),
                'device' => substr((string) $this->GetDevid(), 0, 64),
                'where' => $where,
            ));
        }
    }

    public function WriteForUser($loglevel, $message) {
    }

    /** A class and function, a file and line, or the kind of exception. */
    public static function where($message) {
        $patterns = array('~^Exception: \((\w+)\)~', '~^(?:Fatal error: |trace error: |trace: \d+:)?(/app/[\w./-]+:\d+)~', '~^(\w+(?:->|::)\w+)~');
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message, $found)) {
                return $found[1];
            }
        }
        return 'unknown';
    }

    private function line($facts) {
        file_put_contents('php://stderr', json_encode($facts, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES) . "\n");
    }
}
