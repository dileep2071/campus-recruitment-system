<?php
declare(strict_types=1);

final class WorkspaceController
{
    public function dashboard(): void
    {
        $user = Auth::requireLogin();
        $role = $user['role'];
        $data = ['pageTitle' => 'Dashboard', 'user' => $user];
        if ($role === 'student') {
            $id = (int) $user['id'];
            $data['stats'] = Database::fetchOne('SELECT (SELECT COUNT(*) FROM applications WHERE student_id = ?) AS applications, (SELECT COUNT(*) FROM applications WHERE student_id = ? AND status IN ("shortlisted","interview_scheduled","interviewed","offer_pending")) AS active, (SELECT COUNT(*) FROM interviews WHERE student_id = ? AND status = "scheduled" AND start_at >= NOW()) AS interviews, (SELECT COUNT(*) FROM offers WHERE student_id = ? AND status = "pending") AS offers', [$id, $id, $id, $id]);
            $data['applications'] = Database::fetchAll('SELECT a.*, j.title, j.company, j.location FROM applications a JOIN jobs j ON j.id = a.job_id WHERE a.student_id = ? ORDER BY a.updated_at DESC LIMIT 5', [$id]);
            $data['interviews'] = Database::fetchAll('SELECT i.*, j.title, j.company FROM interviews i JOIN jobs j ON j.id = i.job_id WHERE i.student_id = ? AND i.status = "scheduled" AND i.start_at >= NOW() ORDER BY i.start_at LIMIT 5', [$id]);
            $data['offers'] = Database::fetchAll('SELECT o.*, j.company FROM offers o JOIN jobs j ON j.id = o.job_id WHERE o.student_id = ? ORDER BY o.created_at DESC LIMIT 5', [$id]);
            $data['jobs'] = Database::fetchAll('SELECT j.*, d.title AS drive_title FROM jobs j JOIN drives d ON d.id = j.drive_id WHERE j.status = "approved" AND j.deadline >= CURRENT_DATE AND d.status = "open" AND NOT EXISTS (SELECT 1 FROM applications a WHERE a.job_id = j.id AND a.student_id = ?) ORDER BY j.deadline LIMIT 4', [$id]);
        } elseif ($role === 'recruiter') {
            $id = (int) $user['id'];
            $data['stats'] = Database::fetchOne('SELECT (SELECT COUNT(*) FROM jobs WHERE recruiter_id = ?) AS jobs, (SELECT COUNT(*) FROM applications WHERE recruiter_id = ?) AS applications, (SELECT COUNT(*) FROM interviews WHERE recruiter_id = ? AND status = "scheduled" AND start_at >= NOW()) AS interviews, (SELECT COUNT(*) FROM offers WHERE recruiter_id = ? AND status = "pending") AS offers', [$id, $id, $id, $id]);
            $data['applications'] = Database::fetchAll('SELECT a.*, j.title, j.company, s.name AS student_name, sp.roll_number, sp.branch, sp.cgpa FROM applications a JOIN jobs j ON j.id = a.job_id JOIN users s ON s.id = a.student_id JOIN student_profiles sp ON sp.user_id = s.id WHERE a.recruiter_id = ? ORDER BY a.updated_at DESC LIMIT 6', [$id]);
            $data['jobs'] = Database::fetchAll('SELECT j.*, d.title AS drive_title, (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS application_count FROM jobs j JOIN drives d ON d.id = j.drive_id WHERE j.recruiter_id = ? ORDER BY j.updated_at DESC LIMIT 5', [$id]);
            $data['interviews'] = Database::fetchAll('SELECT i.*, j.title, s.name AS student_name FROM interviews i JOIN jobs j ON j.id = i.job_id JOIN users s ON s.id = i.student_id WHERE i.recruiter_id = ? AND i.status = "scheduled" AND i.start_at >= NOW() ORDER BY i.start_at LIMIT 5', [$id]);
            $data['profile'] = Database::fetchOne('SELECT * FROM recruiter_profiles WHERE user_id = ?', [$id]);
        } else {
            $data['stats'] = Database::fetchOne('SELECT (SELECT COUNT(*) FROM users WHERE role = "recruiter" AND status = "pending") AS pending_recruiters, (SELECT COUNT(*) FROM jobs WHERE status = "pending") AS pending_jobs, (SELECT COUNT(*) FROM applications) AS applications, (SELECT COUNT(*) FROM applications WHERE status = "hired") AS hired');
            $data['pendingJobs'] = Database::fetchAll('SELECT j.*, u.name AS recruiter_name, d.title AS drive_title FROM jobs j JOIN users u ON u.id = j.recruiter_id JOIN drives d ON d.id = j.drive_id WHERE j.status = "pending" ORDER BY j.created_at LIMIT 6');
            $data['pendingRecruiters'] = Database::fetchAll('SELECT u.*, rp.company, rp.designation FROM users u JOIN recruiter_profiles rp ON rp.user_id = u.id WHERE u.role = "recruiter" AND u.status = "pending" ORDER BY u.created_at LIMIT 6');
            $data['applications'] = Database::fetchAll('SELECT a.*, j.title, j.company, s.name AS student_name FROM applications a JOIN jobs j ON j.id = a.job_id JOIN users s ON s.id = a.student_id ORDER BY a.updated_at DESC LIMIT 6');
            $data['messages'] = Database::fetchAll('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 5');
        }
        render('dashboard', $data);
    }

    public function jobs(): void
    {
        $user = Auth::requireLogin();
        $role = $user['role'];
        $params = [];
        $where = [];
        $select = 'SELECT j.*, d.title AS drive_title, d.reference AS drive_reference, d.status AS drive_status, d.start_date, d.end_date, u.name AS recruiter_name, (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS application_count, (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id AND a.status = "hired") AS hired_count FROM jobs j JOIN drives d ON d.id = j.drive_id JOIN users u ON u.id = j.recruiter_id';
        if ($role === 'student') {
            $where[] = 'j.status = "approved"';
            $where[] = 'j.deadline >= CURRENT_DATE';
            $where[] = 'd.status = "open"';
            $where[] = 'd.start_date <= CURRENT_DATE';
            $where[] = 'd.end_date >= CURRENT_DATE';
        } elseif ($role === 'recruiter') {
            $where[] = 'j.recruiter_id = ?'; $params[] = $user['id'];
        }
        $status = (string) ($_GET['status'] ?? '');
        $allowedStatuses = ['pending', 'approved', 'rejected', 'closed'];
        if ($status !== '' && in_array($status, $allowedStatuses, true) && $role !== 'student') { $where[] = 'j.status = ?'; $params[] = $status; }
        $type = (string) ($_GET['type'] ?? '');
        if (in_array($type, ['internship', 'full_time'], true)) { $where[] = 'j.job_type = ?'; $params[] = $type; }
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '' && strlen($q) <= 100) { $where[] = '(j.title LIKE ? OR j.company LIKE ? OR j.reference LIKE ? OR j.location LIKE ?)'; $term = '%' . $q . '%'; array_push($params, $term, $term, $term, $term); }
        $sql = $select . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY j.created_at DESC LIMIT 200';
        $jobs = Database::fetchAll($sql, $params);
        $service = new CampusService();
        $applied = [];
        if ($role === 'student') {
            foreach (Database::fetchAll('SELECT job_id, id, status FROM applications WHERE student_id = ?', [$user['id']]) as $application) $applied[(int) $application['job_id']] = $application;
            foreach ($jobs as &$job) $job['eligibility'] = $service->eligibility($job, $user);
            unset($job);
        }
        render('jobs/index', ['pageTitle' => $role === 'student' ? 'Explore opportunities' : 'Job management', 'user' => $user, 'jobs' => $jobs, 'applied' => $applied, 'filters' => ['q' => $q, 'status' => $status, 'type' => $type]]);
    }

    public function job(): void
    {
        $user = Auth::requireLogin();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $job = $id ? $this->findJob($id, $user) : null;
        if (!$job) { http_response_code(404); render('errors/404', ['pageTitle' => 'Job not found', 'user' => $user]); return; }
        $service = new CampusService();
        $application = null;
        $eligibility = null;
        if ($user['role'] === 'student') {
            $application = Database::fetchOne('SELECT * FROM applications WHERE job_id = ? AND student_id = ?', [$id, $user['id']]);
            $eligibility = $service->eligibility($job, $user);
        }
        $applications = $user['role'] === 'student' ? [] : Database::fetchAll('SELECT a.*, j.title, j.company, j.location, s.name AS student_name, sp.roll_number, sp.branch, sp.cgpa, sp.graduation_year FROM applications a JOIN jobs j ON j.id = a.job_id JOIN users s ON s.id = a.student_id JOIN student_profiles sp ON sp.user_id = s.id WHERE a.job_id = ? ORDER BY a.created_at DESC LIMIT 100', [$id]);
        $drives = $user['role'] === 'recruiter' ? Database::fetchAll('SELECT * FROM drives WHERE status = "open" AND end_date >= CURRENT_DATE ORDER BY end_date') : [];
        render('jobs/show', ['pageTitle' => $job['title'], 'user' => $user, 'job' => $job, 'application' => $application, 'eligibility' => $eligibility, 'applications' => $applications, 'drives' => $drives]);
    }

    public function applications(): void
    {
        $user = Auth::requireLogin();
        $role = $user['role'];
        $params = [];
        $where = [];
        if ($role === 'student') { $where[] = 'a.student_id = ?'; $params[] = $user['id']; }
        elseif ($role === 'recruiter') { $where[] = 'a.recruiter_id = ?'; $params[] = $user['id']; }
        $status = (string) ($_GET['status'] ?? '');
        $statuses = ['applied', 'shortlisted', 'interview_scheduled', 'interviewed', 'offer_pending', 'hired', 'rejected', 'withdrawn', 'offer_declined'];
        if (in_array($status, $statuses, true)) { $where[] = 'a.status = ?'; $params[] = $status; }
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '' && strlen($q) <= 100) {
            $where[] = '(a.reference LIKE ? OR j.title LIKE ? OR j.company LIKE ? OR s.name LIKE ? OR sp.roll_number LIKE ?)';
            $term = '%' . $q . '%'; array_push($params, $term, $term, $term, $term, $term);
        }
        $sql = $this->applicationSelect() . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY a.updated_at DESC, a.id DESC LIMIT 200';
        $applications = Database::fetchAll($sql, $params);
        render('applications/index', ['pageTitle' => 'Applications', 'user' => $user, 'applications' => $applications, 'filters' => ['q' => $q, 'status' => $status], 'statuses' => $statuses]);
    }

    public function application(): void
    {
        $user = Auth::requireLogin();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $application = $id ? (new CampusService())->findApplication($id, $user) : null;
        if (!$application) { http_response_code(404); render('errors/404', ['pageTitle' => 'Application not found', 'user' => $user]); return; }
        $interviews = Database::fetchAll('SELECT * FROM interviews WHERE application_id = ? ORDER BY created_at DESC', [$id]);
        $offers = Database::fetchAll('SELECT * FROM offers WHERE application_id = ? ORDER BY created_at DESC', [$id]);
        $events = applicationEvents($id);
        $profile = Database::fetchOne('SELECT * FROM student_profiles WHERE user_id = ?', [$application['student_id']]);
        render('applications/show', ['pageTitle' => $application['reference'], 'user' => $user, 'application' => $application, 'interviews' => $interviews, 'offers' => $offers, 'events' => $events, 'studentProfile' => $profile]);
    }

    public function interviews(): void
    {
        $user = Auth::requireLogin();
        $role = $user['role'];
        $params = [];
        $where = [];
        if ($role === 'student') { $where[] = 'i.student_id = ?'; $params[] = $user['id']; }
        elseif ($role === 'recruiter') { $where[] = 'i.recruiter_id = ?'; $params[] = $user['id']; }
        $status = (string) ($_GET['status'] ?? '');
        if (in_array($status, ['scheduled', 'completed', 'cancelled', 'no_show'], true)) { $where[] = 'i.status = ?'; $params[] = $status; }
        $sql = 'SELECT i.*, a.reference AS application_reference, j.title, j.company, s.name AS student_name, sp.roll_number, ru.name AS recruiter_name FROM interviews i JOIN applications a ON a.id = i.application_id JOIN jobs j ON j.id = i.job_id JOIN users s ON s.id = i.student_id JOIN student_profiles sp ON sp.user_id = s.id JOIN users ru ON ru.id = i.recruiter_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY i.start_at DESC, i.id DESC LIMIT 200';
        $interviews = Database::fetchAll($sql, $params);
        render('interviews/index', ['pageTitle' => 'Interviews', 'user' => $user, 'interviews' => $interviews, 'status' => $status]);
    }

    public function offers(): void
    {
        $user = Auth::requireLogin();
        $role = $user['role'];
        $params = [];
        $where = [];
        if ($role === 'student') { $where[] = 'o.student_id = ?'; $params[] = $user['id']; }
        elseif ($role === 'recruiter') { $where[] = 'o.recruiter_id = ?'; $params[] = $user['id']; }
        $status = (string) ($_GET['status'] ?? '');
        if (in_array($status, ['pending', 'accepted', 'declined', 'withdrawn'], true)) { $where[] = 'o.status = ?'; $params[] = $status; }
        $sql = 'SELECT o.*, a.reference AS application_reference, j.title AS job_title, j.company, s.name AS student_name, sp.roll_number, ru.name AS recruiter_name FROM offers o JOIN applications a ON a.id = o.application_id JOIN jobs j ON j.id = o.job_id JOIN users s ON s.id = o.student_id JOIN student_profiles sp ON sp.user_id = s.id JOIN users ru ON ru.id = o.recruiter_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY o.created_at DESC, o.id DESC LIMIT 200';
        $offers = Database::fetchAll($sql, $params);
        render('offers/index', ['pageTitle' => 'Offers', 'user' => $user, 'offers' => $offers, 'status' => $status]);
    }

    private function findJob(int $id, array $user): ?array
    {
        $sql = 'SELECT j.*, d.title AS drive_title, d.reference AS drive_reference, d.status AS drive_status, d.start_date AS drive_start, d.end_date AS drive_end, u.name AS recruiter_name, u.email AS recruiter_email, u.status AS recruiter_status, rp.company AS profile_company, rp.designation, rp.about AS company_about, rp.website FROM jobs j JOIN drives d ON d.id = j.drive_id JOIN users u ON u.id = j.recruiter_id JOIN recruiter_profiles rp ON rp.user_id = u.id WHERE j.id = ?';
        $params = [$id];
        if ($user['role'] === 'student') { $sql .= ' AND j.status = "approved"'; }
        elseif ($user['role'] === 'recruiter') { $sql .= ' AND j.recruiter_id = ?'; $params[] = $user['id']; }
        return Database::fetchOne($sql, $params);
    }

    private function applicationSelect(): string
    {
        return 'SELECT a.*, j.title, j.company, j.location, j.job_type, j.deadline, s.name AS student_name, s.email AS student_email, sp.roll_number, sp.branch, sp.cgpa, sp.graduation_year, ru.name AS recruiter_name FROM applications a JOIN jobs j ON j.id = a.job_id JOIN users s ON s.id = a.student_id JOIN student_profiles sp ON sp.user_id = s.id JOIN users ru ON ru.id = a.recruiter_id';
    }
}
