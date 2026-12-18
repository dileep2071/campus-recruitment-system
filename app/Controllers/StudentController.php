<?php
declare(strict_types=1);

final class StudentController
{
    public function apply(): void
    {
        $student = Auth::requireRole('student');
        $jobId = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$jobId) throw new DomainException('Choose a valid job.');
        $result = (new CampusService())->apply($jobId, $_POST, $student);
        logActivity('application_submitted', $result['reference'] . ' submitted', (int) $student['id']);
        flash('success', 'Application ' . $result['reference'] . ' submitted successfully.');
        redirect('application', ['id' => $result['id']]);
    }

    public function withdraw(): void
    {
        $student = Auth::requireRole('student');
        $id = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) throw new DomainException('Application not found.');
        $result = (new CampusService())->withdrawApplication($id, $student);
        logActivity('application_withdrawn', $result['reference'] . ' withdrawn', (int) $student['id']);
        flash('success', 'Application withdrawn.');
        redirect('application', ['id' => $id]);
    }

    public function respondOffer(): void
    {
        $student = Auth::requireRole('student');
        $id = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $decision = (string) ($_POST['decision'] ?? '');
        if (!$id) throw new DomainException('Offer not found.');
        $result = (new CampusService())->respondOffer($id, $decision, $student);
        logActivity('offer_' . $decision, $result['reference'] . ' ' . $decision, (int) $student['id']);
        flash('success', 'Offer ' . $decision . '. The placement office and recruiter have been notified.');
        redirect('offers');
    }
}
