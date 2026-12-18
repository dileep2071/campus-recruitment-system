<?php
declare(strict_types=1);

final class AuthController
{
    public function login(): void
    {
        if ($user = Auth::user()) redirect(Auth::homeRoute($user));
        render('auth/login', ['pageTitle' => 'Sign in', 'layout' => 'auth']);
    }

    public function loginSubmit(): void
    {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150 || strlen($password) > 255) {
            flash('danger', 'Enter a valid email and password.');
            redirect('login');
        }
        $result = Auth::attempt($email, $password);
        if (!$result['success']) {
            flash('danger', $result['message']);
            redirect('login');
        }
        flash('success', 'Welcome back, ' . $result['user']['name'] . '.');
        redirect(Auth::homeRoute($result['user']));
    }

    public function register(): void
    {
        if ($user = Auth::user()) redirect(Auth::homeRoute($user));
        render('auth/register', ['pageTitle' => 'Create a profile', 'layout' => 'auth']);
    }

    public function registerSubmit(): void
    {
        $window = (int) ($_SESSION['register_window'] ?? time());
        $count = (int) ($_SESSION['register_count'] ?? 0);
        if (time() - $window > 3600) { $window = time(); $count = 0; }
        if ($count >= 5) throw new DomainException('Too many registration attempts. Please try again later.');
        $role = (string) ($_POST['role'] ?? 'student');
        if (!in_array($role, ['student', 'recruiter'], true)) throw new DomainException('Choose a student or recruiter profile.');
        $data = $this->profileData($role, null);
        $password = (string) ($_POST['password'] ?? '');
        $confirmation = (string) ($_POST['password_confirmation'] ?? '');
        $this->validateNewPassword($password, $confirmation);
        if (Database::fetchOne('SELECT id FROM users WHERE email = ?', [$data['email']])) throw new DomainException('An account with this email already exists.');
        if ($role === 'student' && Database::fetchOne('SELECT user_id FROM student_profiles WHERE roll_number = ?', [$data['roll_number']])) throw new DomainException('This roll number is already registered.');
        try {
            $result = Database::transaction(function () use ($role, $data, $password): array {
                $status = $role === 'recruiter' ? 'pending' : 'active';
                $id = Database::insert('INSERT INTO users (name, email, phone, password, role, status) VALUES (?, ?, ?, ?, ?, ?)', [$data['name'], $data['email'], $data['phone'], password_hash($password, PASSWORD_DEFAULT), $role, $status]);
                if ($role === 'student') {
                    Database::insert('INSERT INTO student_profiles (user_id, roll_number, branch, graduation_year, cgpa, skills, bio) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $data['roll_number'], $data['branch'], $data['graduation_year'], $data['cgpa'], $data['skills'], $data['bio']]);
                } else {
                    Database::insert('INSERT INTO recruiter_profiles (user_id, company, designation, website, about) VALUES (?, ?, ?, ?, ?)', [$id, $data['company'], $data['designation'], $data['website'], $data['about']]);
                    notifyAdmins('Recruiter approval requested', $data['company'] . ' · ' . $data['name'] . ' · ' . $data['email']);
                }
                return ['id' => $id, 'status' => $status];
            });
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') throw new DomainException('The email or roll number is already registered.');
            throw $exception;
        }
        $_SESSION['register_window'] = $window;
        $_SESSION['register_count'] = $count + 1;
        logActivity('registration', ucfirst($role) . ' profile created: ' . $data['email'], $result['id']);
        flash('success', $role === 'recruiter' ? 'Your recruiter profile is pending placement-office approval.' : 'Your student profile is ready. Sign in to upload a resume and explore drives.');
        redirect('login');
    }

    public function logout(): void
    {
        $user = Auth::user();
        if ($user) logActivity('logout', 'User signed out', (int) $user['id']);
        Auth::logout();
        flash('success', 'You have been signed out securely.');
        redirect('home');
    }

    public function profile(): void
    {
        $user = Auth::requireLogin();
        $profile = $user['role'] === 'student'
            ? Database::fetchOne('SELECT sp.*, r.original_name AS resume_name, r.size_bytes, r.created_at AS resume_created FROM student_profiles sp LEFT JOIN resumes r ON r.id = sp.resume_id WHERE sp.user_id = ?', [$user['id']])
            : ($user['role'] === 'recruiter' ? Database::fetchOne('SELECT * FROM recruiter_profiles WHERE user_id = ?', [$user['id']]) : null);
        $resumes = $user['role'] === 'student' ? Database::fetchAll('SELECT * FROM resumes WHERE user_id = ? ORDER BY id DESC LIMIT 10', [$user['id']]) : [];
        render('auth/profile', ['pageTitle' => 'My profile', 'user' => $user, 'profile' => $profile, 'resumes' => $resumes]);
    }

    public function updateProfile(): void
    {
        $user = Auth::requireLogin();
        $data = $this->profileData($user['role'], $user);
        Database::transaction(function () use ($user, $data): void {
            Database::query('UPDATE users SET name = ?, phone = ? WHERE id = ?', [$data['name'], $data['phone'], $user['id']]);
            if ($user['role'] === 'student') {
                if (Database::fetchOne('SELECT user_id FROM student_profiles WHERE roll_number = ? AND user_id <> ?', [$data['roll_number'], $user['id']])) throw new DomainException('This roll number is already registered.');
                Database::query('UPDATE student_profiles SET roll_number = ?, branch = ?, graduation_year = ?, cgpa = ?, skills = ?, bio = ? WHERE user_id = ?', [$data['roll_number'], $data['branch'], $data['graduation_year'], $data['cgpa'], $data['skills'], $data['bio'], $user['id']]);
            } elseif ($user['role'] === 'recruiter') {
                Database::query('UPDATE recruiter_profiles SET company = ?, designation = ?, website = ?, about = ? WHERE user_id = ?', [$data['company'], $data['designation'], $data['website'], $data['about'], $user['id']]);
            }
        });
        logActivity('profile_updated', 'Profile details updated', (int) $user['id']);
        flash('success', 'Your profile has been updated.');
        redirect('profile');
    }

    public function updatePassword(): void
    {
        $user = Auth::requireLogin();
        $record = Database::fetchOne('SELECT password FROM users WHERE id = ?', [$user['id']]);
        if (!$record || !password_verify((string) ($_POST['current_password'] ?? ''), $record['password'])) throw new DomainException('Your current password is incorrect.');
        $password = (string) ($_POST['password'] ?? '');
        $this->validateNewPassword($password, (string) ($_POST['password_confirmation'] ?? ''));
        Database::query('UPDATE users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        logActivity('password_changed', 'Password changed', (int) $user['id']);
        flash('success', 'Your password has been changed.');
        redirect('profile');
    }

    public function uploadResume(): void
    {
        $user = Auth::requireRole('student');
        $file = $_FILES['resume'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new DomainException('Choose a PDF resume to upload.');
        $maxMb = max(1, min(5, (int) setting('max_resume_mb', '2')));
        $size = (int) ($file['size'] ?? 0);
        if ($size < 100 || $size > $maxMb * 1024 * 1024) throw new DomainException('Resume must be between 100 bytes and ' . $maxMb . ' MB.');
        if (!is_uploaded_file($file['tmp_name'])) throw new DomainException('The uploaded file could not be verified.');
        $original = basename(str_replace('\\', '/', (string) ($file['name'] ?? '')));
        $original = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $original) ?? '');
        if ($original === '' || strlen($original) > 255 || !preg_match('/\.pdf$/i', $original)) throw new DomainException('The resume filename must end in .pdf.');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $handle = fopen($file['tmp_name'], 'rb');
        $signature = $handle ? fread($handle, 8) : '';
        if ($handle) fclose($handle);
        if ($mime !== 'application/pdf' || !str_starts_with((string) $signature, '%PDF-')) throw new DomainException('Only a valid PDF resume is accepted.');
        $stored = bin2hex(random_bytes(20)) . '.pdf';
        $destination = STORAGE_PATH . '/resumes/' . $stored;
        if (!move_uploaded_file($file['tmp_name'], $destination)) throw new DomainException('The resume could not be stored. Check storage permissions.');
        chmod($destination, 0640);
        try {
            $service = new CampusService();
            $service->attachResume((int) $user['id'], $original, $stored, $mime, $size);
        } catch (Throwable $exception) {
            @unlink($destination);
            throw $exception;
        }
        logActivity('resume_uploaded', 'Private PDF resume uploaded: ' . $original, (int) $user['id']);
        flash('success', 'Your private PDF resume is now attached to new applications.');
        redirect('profile');
    }

    public function resume(): void
    {
        $user = Auth::requireLogin();
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) { http_response_code(404); exit('Resume not found.'); }
        try { $resume = (new CampusService())->resumeForDownload($id, $user); }
        catch (DomainException $exception) { http_response_code(404); exit('Resume not found.'); }
        logActivity('resume_downloaded', 'Private resume downloaded: ' . $resume['original_name'], (int) $user['id']);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . filesize($resume['path']));
        header('Content-Disposition: inline; filename="resume-' . $resume['id'] . '.pdf"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($resume['path']);
        exit;
    }

    public function notifications(): void
    {
        $user = Auth::requireLogin();
        $items = Database::fetchAll('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100', [$user['id']]);
        render('auth/notifications', ['pageTitle' => 'Notifications', 'user' => $user, 'items' => $items]);
    }

    public function readNotifications(): void
    {
        $user = Auth::requireLogin();
        Database::query('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$user['id']]);
        flash('success', 'All notifications marked as read.');
        redirect('notifications');
    }

    private function profileData(string $role, ?array $user): array
    {
        $data = [
            'name' => requiredText($_POST['name'] ?? '', 'Full name', 2, 100),
            'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
        ];
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL) || strlen($data['email']) > 150) throw new DomainException('Enter a valid email address.');
        if (!validPhone($data['phone'])) throw new DomainException('Enter a valid phone number.');
        if ($user && $data['email'] !== $user['email']) throw new DomainException('Email changes are disabled in this demo. Contact the placement office.');
        if ($role === 'admin') return $data;
        if ($role === 'student') {
            $year = filter_var($_POST['graduation_year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
            $cgpa = trim((string) ($_POST['cgpa'] ?? ''));
            if (!$year || !preg_match('/^(?:10(?:\.0{1,2})?|[0-9](?:\.[0-9]{1,2})?)$/', $cgpa)) throw new DomainException('Enter a valid graduation year and CGPA from 0 to 10.');
            $branch = strtoupper(trim((string) ($_POST['branch'] ?? '')));
            if (!in_array($branch, ['CSE', 'IT', 'ECE', 'EEE', 'ME', 'CE'], true)) throw new DomainException('Choose a valid branch.');
            return $data + [
                'roll_number' => requiredText($_POST['roll_number'] ?? '', 'Roll number', 3, 40),
                'branch' => $branch,
                'graduation_year' => $year,
                'cgpa' => number_format((float) $cgpa, 2, '.', ''),
                'skills' => $this->optionalText($_POST['skills'] ?? '', 'Skills', 1000),
                'bio' => $this->optionalText($_POST['bio'] ?? '', 'Bio', 1000),
            ];
        }
        if ($role === 'recruiter') {
            $website = strtolower(trim((string) ($_POST['website'] ?? '')));
            if ($website !== '' && (!filter_var($website, FILTER_VALIDATE_URL) || !in_array(parse_url($website, PHP_URL_SCHEME), ['http', 'https'], true) || strlen($website) > 255)) throw new DomainException('Website must be a valid http or https URL.');
            return $data + [
                'company' => requiredText($_POST['company'] ?? '', 'Company', 2, 120),
                'designation' => requiredText($_POST['designation'] ?? '', 'Designation', 2, 100),
                'website' => $website !== '' ? $website : null,
                'about' => $this->optionalText($_POST['about'] ?? '', 'Company description', 1500),
            ];
        }
        throw new DomainException('Invalid profile role.');
    }

    private function optionalText(mixed $value, string $label, int $max): ?string
    {
        $text = trim((string) $value);
        if (strlen($text) > $max) throw new DomainException($label . ' cannot exceed ' . $max . ' characters.');
        return $text !== '' ? $text : null;
    }

    private function validateNewPassword(string $password, string $confirmation): void
    {
        if (strlen($password) < 10 || strlen($password) > 72 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) throw new DomainException('Password must be 10–72 characters and include a letter and a number.');
        if (!hash_equals($password, $confirmation)) throw new DomainException('Password confirmation does not match.');
    }
}
