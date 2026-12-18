<?php
declare(strict_types=1);

// The PHP development server falls back to index.php for missing static files.
// Only the public entry point and its directory may execute this controller.
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$scriptDirectory = dirname($scriptName);
$allowedPaths = [$scriptName, '/'];
if ($scriptDirectory !== '/' && $scriptDirectory !== '.') {
    $allowedPaths[] = $scriptDirectory;
    $allowedPaths[] = rtrim($scriptDirectory, '/') . '/';
}
if (!is_string($requestPath) || !in_array(rawurldecode($requestPath), $allowedPaths, true)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    exit('Not found.');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$routes = [
    'home' => ['GET', PublicController::class, 'home'],
    'drives' => ['GET', PublicController::class, 'drives'],
    'public-job' => ['GET', PublicController::class, 'job'],
    'about' => ['GET', PublicController::class, 'about'],
    'contact' => ['GET', PublicController::class, 'contact'],
    'contact-submit' => ['POST', PublicController::class, 'contactSubmit'],
    'login' => ['GET', AuthController::class, 'login'],
    'login-submit' => ['POST', AuthController::class, 'loginSubmit'],
    'register' => ['GET', AuthController::class, 'register'],
    'register-submit' => ['POST', AuthController::class, 'registerSubmit'],
    'logout' => ['POST', AuthController::class, 'logout'],
    'dashboard' => ['GET', WorkspaceController::class, 'dashboard'],
    'jobs' => ['GET', WorkspaceController::class, 'jobs'],
    'job' => ['GET', WorkspaceController::class, 'job'],
    'applications' => ['GET', WorkspaceController::class, 'applications'],
    'application' => ['GET', WorkspaceController::class, 'application'],
    'interviews' => ['GET', WorkspaceController::class, 'interviews'],
    'offers' => ['GET', WorkspaceController::class, 'offers'],
    'profile' => ['GET', AuthController::class, 'profile'],
    'profile-update' => ['POST', AuthController::class, 'updateProfile'],
    'password-update' => ['POST', AuthController::class, 'updatePassword'],
    'resume-upload' => ['POST', AuthController::class, 'uploadResume'],
    'resume' => ['GET', AuthController::class, 'resume'],
    'notifications' => ['GET', AuthController::class, 'notifications'],
    'notifications-read' => ['POST', AuthController::class, 'readNotifications'],
    'student-apply' => ['POST', StudentController::class, 'apply'],
    'student-withdraw' => ['POST', StudentController::class, 'withdraw'],
    'student-offer-response' => ['POST', StudentController::class, 'respondOffer'],
    'recruiter-job-form' => ['GET', RecruiterController::class, 'jobForm'],
    'recruiter-job-save' => ['POST', RecruiterController::class, 'saveJob'],
    'recruiter-job-close' => ['POST', RecruiterController::class, 'closeJob'],
    'recruiter-application-review' => ['POST', RecruiterController::class, 'reviewApplication'],
    'recruiter-interview-schedule' => ['POST', RecruiterController::class, 'scheduleInterview'],
    'recruiter-interview-update' => ['POST', RecruiterController::class, 'updateInterview'],
    'recruiter-offer-create' => ['POST', RecruiterController::class, 'createOffer'],
    'recruiter-offer-withdraw' => ['POST', RecruiterController::class, 'withdrawOffer'],
    'admin-job-review' => ['POST', AdminController::class, 'reviewJob'],
    'admin-job-close' => ['POST', AdminController::class, 'closeJob'],
    'admin-drives' => ['GET', AdminController::class, 'drives'],
    'admin-drive-form' => ['GET', AdminController::class, 'driveForm'],
    'admin-drive-save' => ['POST', AdminController::class, 'saveDrive'],
    'admin-users' => ['GET', AdminController::class, 'users'],
    'admin-user-status' => ['POST', AdminController::class, 'updateUser'],
    'admin-application-review' => ['POST', AdminController::class, 'reviewApplication'],
    'admin-interview-update' => ['POST', AdminController::class, 'updateInterview'],
    'admin-offer-withdraw' => ['POST', AdminController::class, 'withdrawOffer'],
    'admin-messages' => ['GET', AdminController::class, 'messages'],
    'admin-message-update' => ['POST', AdminController::class, 'updateMessage'],
    'admin-reports' => ['GET', AdminController::class, 'reports'],
    'admin-reports-export' => ['GET', AdminController::class, 'exportReports'],
    'admin-settings' => ['GET', AdminController::class, 'settings'],
    'admin-settings-save' => ['POST', AdminController::class, 'saveSettings'],
    'admin-activity' => ['GET', AdminController::class, 'activity'],
];

$route = (string) ($_GET['r'] ?? 'home');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

try {
    if (!preg_match('/^[a-z0-9-]{1,60}$/', $route) || !isset($routes[$route])) {
        http_response_code(404);
        render('errors/404', ['pageTitle' => 'Page not found', 'user' => Auth::user(), 'layout' => Auth::user() ? 'dashboard' : 'public']);
        exit;
    }
    if (!in_array($method, ['GET', 'POST'], true) || $routes[$route][0] !== $method) {
        http_response_code(405);
        header('Allow: ' . $routes[$route][0]);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Method not allowed. This action requires ' . $routes[$route][0] . '.');
    }
    if ($method === 'POST') verifyCsrf();
    [, $class, $action] = $routes[$route];
    $controller = new $class();
    $controller->$action();
} catch (DomainException $exception) {
    if ($method === 'POST') {
        flash('danger', $exception->getMessage());
        $return = (string) ($_POST['return_route'] ?? '');
        $id = filter_var($_POST['return_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (isset($routes[$return]) && $routes[$return][0] === 'GET') redirect($return, $id ? ['id' => $id] : []);
        $user = null;
        try { $user = Auth::user(); } catch (Throwable $ignored) {}
        redirect($user ? Auth::homeRoute($user) : 'home');
    }
    http_response_code(422);
    $user = null;
    try { $user = Auth::user(); } catch (Throwable $ignored) {}
    render('errors/422', ['pageTitle' => 'Request could not be completed', 'user' => $user, 'layout' => $user ? 'dashboard' : 'public', 'message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('CampusConnect request failed: ' . $exception->getMessage() . "\n" . $exception->getTraceAsString());
    http_response_code(500);
    $user = null;
    try { $user = Auth::user(); } catch (Throwable $ignored) {}
    render('errors/500', ['pageTitle' => 'Temporary error', 'user' => $user, 'layout' => $user ? 'dashboard' : 'public', 'message' => APP_DEBUG ? $exception->getMessage() : 'The request could not be completed. Please try again or contact the placement office.']);
}
