<?php
// api_init.php
// Centralized script for API initialization.
// --- 1. IMMEDIATE CORS & PREFLIGHT HANDLING ---
// These must be first. If a fatal error occurs later, the browser
// will have at least received these headers.
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

// Handle the browser's preflight 'OPTIONS' request.
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204); // No Content
    exit();
}

// --- 2. SUPER-ROBUST ERROR & SHUTDOWN HANDLING ---

// Set the final content type for all responses.
header("Content-Type: application/json; charset=UTF-8");

// Log errors, but don't display them directly as they would break JSON output.
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// This function runs when the script is about to shut down.
// It's our last chance to catch a fatal error (like a parse error).
register_shutdown_function(function () {
    $error = error_get_last();

    // Check if it was a fatal error that we need to handle.
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR])) {
        
        // If headers have already been sent, it's too late to send a clean JSON response.
        if (headers_sent()) {
            return;
        }

        // Clean any accidental output that came before the error.
        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        // Send a 500 Internal Server Error status code.
        http_response_code(500);

        // Manually send CORS and Content-Type headers again to be absolutely sure.
        header("Access-Control-Allow-Origin: *");
        header("Content-Type: application/json; charset=UTF-8");

        // Output a clean JSON error message with debug info.
        echo json_encode([
            'status' => 'fatal_error',
            'message' => 'A fatal server error occurred. The script was halted.',
            'error_details' => [
                'type'    => $error['type'],
                'message' => $error['message'],
                'file'    => $error['file'],
                'line'    => $error['line'],
            ]
        ]);
        exit();
    }
});

// This handles catchable exceptions (e.g., from 'throw new Exception' or PDO).
set_exception_handler(function($exception) {
    if (headers_sent()) {
        return;
    }
    
    if (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code(500); // Internal Server Error

    // Headers should already be set, but we can re-affirm them.
    header("Access-Control-Allow-Origin: *");
    header("Content-Type: application/json; charset=UTF-8");

    echo json_encode([
        'status' => 'exception',
        'message' => $exception->getMessage(),
        'exception_details' => [
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]
    ]);
    exit();
});

// --- 3. DATABASE CONNECTION ---
// Now, try to connect. If this fails with a parse error or fatal error,
// the shutdown handler will catch it. If it throws a standard Exception,
// the exception handler will catch it.
require_once 'database.php'; // This script provides the $pdo variable.

?>