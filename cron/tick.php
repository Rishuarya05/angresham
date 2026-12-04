<?php
/**
 * AngResham — "heartbeat" that keeps store automation running without any server setup.
 * Store and admin pages ping this in the background (navigator.sendBeacon, at most every 10 minutes
 * per browser). The visitor never waits: we answer immediately and run the due jobs afterwards.
 * run_automations() itself refuses to run more than once every 10 minutes or twice at once.
 */
require_once __DIR__ . '/../config/config.php';
session_write_close();                  // don't hold the visitor's session lock while jobs run

ignore_user_abort(true);
http_response_code(204);
header('Content-Length: 0');
header('Connection: close');
while (ob_get_level() > 0) { ob_end_flush(); }
flush();

try { run_automations(false); } catch (Throwable $e) { log_activity('automation_error', 'store', null, 'tick: ' . $e->getMessage()); }
