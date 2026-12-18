<?php
declare(strict_types=1);

final class PublicController
{
    public function home(): void
    {
        $user = Auth::user();
        $jobs = Database::fetchAll('SELECT j.*, d.title AS drive_title FROM jobs j JOIN drives d ON d.id = j.drive_id WHERE j.status = "approved" AND j.deadline >= CURRENT_DATE AND d.status = "open" ORDER BY j.created_at DESC LIMIT 3');
        $stats = Database::fetchOne('SELECT (SELECT COUNT(*) FROM jobs WHERE status = "approved") AS jobs, (SELECT COUNT(*) FROM drives WHERE status = "open") AS drives, (SELECT COUNT(*) FROM users WHERE role = "recruiter" AND status = "active") AS recruiters, (SELECT COUNT(*) FROM applications WHERE status = "hired") AS hired');
        render('public/home', ['pageTitle' => 'Campus recruitment, clearly connected', 'user' => $user, 'layout' => 'public', 'jobs' => $jobs, 'stats' => $stats]);
    }

    public function drives(): void
    {
        $user = Auth::user();
        $drives = Database::fetchAll('SELECT d.*, COUNT(j.id) AS job_count FROM drives d LEFT JOIN jobs j ON j.drive_id = d.id AND j.status = "approved" WHERE d.status = "open" AND d.start_date <= CURRENT_DATE AND d.end_date >= CURRENT_DATE GROUP BY d.id ORDER BY d.end_date');
        $jobs = Database::fetchAll('SELECT j.*, d.title AS drive_title, d.reference AS drive_reference FROM jobs j JOIN drives d ON d.id = j.drive_id WHERE j.status = "approved" AND j.deadline >= CURRENT_DATE AND d.status = "open" AND d.start_date <= CURRENT_DATE AND d.end_date >= CURRENT_DATE ORDER BY j.deadline, j.id DESC');
        render('public/drives', ['pageTitle' => 'Placement drives', 'user' => $user, 'layout' => 'public', 'drives' => $drives, 'jobs' => $jobs]);
    }

    public function job(): void
    {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) { http_response_code(404); render('errors/404', ['pageTitle' => 'Job not found', 'layout' => 'public']); return; }
        $job = Database::fetchOne('SELECT j.*, d.title AS drive_title, d.reference AS drive_reference, d.start_date, d.end_date, rp.about AS company_about, rp.website FROM jobs j JOIN drives d ON d.id = j.drive_id JOIN recruiter_profiles rp ON rp.user_id = j.recruiter_id WHERE j.id = ? AND j.status = "approved" AND j.deadline >= CURRENT_DATE AND d.status = "open"', [$id]);
        if (!$job) { http_response_code(404); render('errors/404', ['pageTitle' => 'Job not found', 'layout' => 'public']); return; }
        render('public/job', ['pageTitle' => $job['title'], 'user' => Auth::user(), 'layout' => 'public', 'job' => $job]);
    }

    public function about(): void
    {
        render('public/about', ['pageTitle' => 'How CampusConnect works', 'user' => Auth::user(), 'layout' => 'public']);
    }

    public function contact(): void
    {
        render('public/contact', ['pageTitle' => 'Contact the placement office', 'user' => Auth::user(), 'layout' => 'public']);
    }

    public function contactSubmit(): void
    {
        $window = (int) ($_SESSION['contact_window'] ?? time());
        $count = (int) ($_SESSION['contact_count'] ?? 0);
        if (time() - $window > 600) { $window = time(); $count = 0; }
        if ($count >= 3) throw new DomainException('Too many messages. Please wait ten minutes and try again.');
        $name = requiredText($_POST['name'] ?? '', 'Name', 2, 100);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) throw new DomainException('Enter a valid email address.');
        $phone = trim((string) ($_POST['phone'] ?? ''));
        if ($phone !== '' && !validPhone($phone)) throw new DomainException('Enter a valid phone number.');
        $subject = requiredText($_POST['subject'] ?? '', 'Subject', 3, 150);
        $message = requiredText($_POST['message'] ?? '', 'Message', 10, 2000);
        Database::insert('INSERT INTO contact_messages (name, email, phone, subject, message) VALUES (?, ?, ?, ?, ?)', [$name, $email, $phone !== '' ? $phone : null, $subject, $message]);
        $_SESSION['contact_window'] = $window;
        $_SESSION['contact_count'] = $count + 1;
        notifyAdmins('New placement enquiry', $subject . ' from ' . $name . '.');
        logActivity('contact_message', 'Public placement enquiry: ' . $subject);
        flash('success', 'Your message has been sent to the fictional placement office.');
        redirect('contact');
    }
}
