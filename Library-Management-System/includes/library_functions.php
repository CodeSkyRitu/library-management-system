<?php
/**
 * Core Library Business Logic & Transactional Helpers
 */

declare(strict_types=1);

/**
 * Fetch the single-row library configuration rules.
 */
function get_library_settings(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM library_settings WHERE id = 1 LIMIT 1');
    $settings = $stmt->fetch();

    if (!$settings) {
        return [
            'id'                    => 1,
            'library_name'          => 'BookShelf College Library',
            'loan_days'             => 14,
            'max_loans_per_member'  => 5,
            'max_renewals'          => 2,
            'fine_per_day'          => '1.00',
            'reservation_hold_days' => 3,
        ];
    }

    return $settings;
}

/**
 * Keep overdue loans and expired reservations synchronized with the current date.
 */
function sync_overdue_and_expired_records(PDO $pdo): void
{
    // 1. Mark active loans past due_date as overdue
    $pdo->exec(
        "UPDATE loans
         SET status = 'overdue'
         WHERE status = 'active' AND due_date < CURDATE()"
    );

    // 2. Release copies held by expired 'ready' reservations
    $expiredStmt = $pdo->query(
        "SELECT id, copy_id FROM reservations
         WHERE status = 'ready' AND expires_at IS NOT NULL AND expires_at < NOW()"
    );
    $expiredRows = $expiredStmt->fetchAll();

    if (!empty($expiredRows)) {
        $pdo->beginTransaction();
        try {
            $updateRes = $pdo->prepare(
                "UPDATE reservations SET status = 'expired' WHERE id = :id AND status = 'ready'"
            );
            $releaseCopy = $pdo->prepare(
                "UPDATE book_copies SET status = 'available' WHERE id = :copy_id AND status = 'reserved'"
            );

            foreach ($expiredRows as $row) {
                $updateRes->execute([':id' => (int) $row['id']]);
                if (!empty($row['copy_id'])) {
                    $releaseCopy->execute([':copy_id' => (int) $row['copy_id']]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('BookShelf sync error: ' . $e->getMessage());
        }
    }
}

/**
 * Calculate whole days overdue between due_date and endDate (defaults to today).
 */
function calculate_overdue_days(string $dueDate, ?string $endDate = null): int
{
    $due = new DateTimeImmutable($dueDate);
    $end = new DateTimeImmutable($endDate ?? date('Y-m-d'));
    if ($end <= $due) {
        return 0;
    }
    return (int) $due->diff($end)->days;
}

/**
 * Calculate overdue fine amount using configured daily rate.
 */
function calculate_estimated_fine(string $dueDate, float $finePerDay, ?string $endDate = null): float
{
    $days = calculate_overdue_days($dueDate, $endDate);
    return round($days * $finePerDay, 2);
}

/**
 * Render an accessible status badge with both icon and text label (never color alone).
 */
function render_status_badge(string $status): string
{
    $map = [
        'available'   => ['bg-success-subtle text-success border border-success-subtle', 'bi-check-circle-fill', 'Available'],
        'active'      => ['bg-primary-subtle text-primary border border-primary-subtle', 'bi-check-circle-fill', 'Active'],
        'on_loan'     => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'bi-book-half', 'On Loan'],
        'reserved'    => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'bi-bookmark-check-fill', 'Reserved'],
        'ready'       => ['bg-success-subtle text-success border border-success-subtle', 'bi-bag-check-fill', 'Ready for Collection'],
        'pending'     => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'bi-hourglass-split', 'Pending'],
        'fulfilled'   => ['bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle', 'bi-check2-all', 'Fulfilled'],
        'returned'    => ['bg-success-subtle text-success border border-success-subtle', 'bi-arrow-return-left', 'Returned'],
        'overdue'     => ['bg-danger-subtle text-danger border border-danger-subtle', 'bi-exclamation-triangle-fill', 'Overdue'],
        'unpaid'      => ['bg-danger-subtle text-danger border border-danger-subtle', 'bi-exclamation-circle-fill', 'Unpaid'],
        'paid'        => ['bg-success-subtle text-success border border-success-subtle', 'bi-check-circle-fill', 'Paid'],
        'waived'      => ['bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle', 'bi-slash-circle', 'Waived'],
        'suspended'   => ['bg-danger-subtle text-danger border border-danger-subtle', 'bi-person-x-fill', 'Suspended'],
        'maintenance' => ['bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle', 'bi-tools', 'Maintenance'],
        'retired'     => ['bg-dark-subtle text-dark-emphasis border border-dark-subtle', 'bi-archive-fill', 'Retired'],
        'cancelled'   => ['bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle', 'bi-x-circle', 'Cancelled'],
        'expired'     => ['bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle', 'bi-clock-history', 'Expired'],
        'inactive'    => ['bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle', 'bi-eye-slash', 'Inactive'],
        'good'        => ['bg-success-subtle text-success border border-success-subtle', 'bi-hand-thumbs-up-fill', 'Good'],
        'fair'        => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'bi-dash-circle-fill', 'Fair'],
        'damaged'     => ['bg-danger-subtle text-danger border border-danger-subtle', 'bi-exclamation-octagon-fill', 'Damaged'],
    ];

    $key = strtolower(trim($status));
    [$cls, $icon, $label] = $map[$key] ?? ['bg-secondary-subtle text-secondary-emphasis border', 'bi-info-circle', ucfirst($key)];

    return sprintf(
        '<span class="badge rounded-1 fw-medium d-inline-flex align-items-center gap-1 %s"><i class="bi %s" aria-hidden="true"></i><span>%s</span></span>',
        $cls,
        $icon,
        e($label)
    );
}

/**
 * Issue a specific physical copy to a member.
 *
 * @return array{ok: bool, message: string, loan_id?: int}
 */
function issue_book_copy(PDO $pdo, int $copyId, int $memberId, int $staffId, ?string $notes = null): array
{
    $settings = get_library_settings($pdo);
    $loanDays = (int) $settings['loan_days'];
    $maxLoans = (int) $settings['max_loans_per_member'];

    $pdo->beginTransaction();
    try {
        // Lock copy row to prevent concurrent double-issuing
        $copyStmt = $pdo->prepare(
            'SELECT bc.*, b.title, b.is_active
             FROM book_copies bc
             INNER JOIN books b ON b.id = bc.book_id
             WHERE bc.id = :id
             FOR UPDATE'
        );
        $copyStmt->execute([':id' => $copyId]);
        $copy = $copyStmt->fetch();

        if (!$copy) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'The selected book copy could not be found.'];
        }
        if ((int) $copy['is_active'] !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This book title is currently deactivated and cannot be issued.'];
        }
        if ($copy['status'] !== 'available') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Copy ' . $copy['accession_number'] . ' is not available (current status: ' . $copy['status'] . ').'];
        }

        // Verify member exists, is active, and has role 'member'
        $memberStmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.status, r.name AS role_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id
             LIMIT 1"
        );
        $memberStmt->execute([':id' => $memberId]);
        $member = $memberStmt->fetch();

        if (!$member || $member['role_name'] !== 'member') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Please select a valid library member account.'];
        }
        if ($member['status'] !== 'active') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This member account is suspended and cannot borrow books.'];
        }

        // Enforce active loan limit
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM loans WHERE user_id = :uid AND status IN ('active', 'overdue')"
        );
        $countStmt->execute([':uid' => $memberId]);
        $activeLoans = (int) $countStmt->fetchColumn();

        if ($activeLoans >= $maxLoans) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Member has reached the configured loan limit of ' . $maxLoans . ' active books.'];
        }

        $issueDate = date('Y-m-d');
        $dueDate = date('Y-m-d', strtotime('+' . $loanDays . ' days'));

        $insertLoan = $pdo->prepare(
            "INSERT INTO loans (copy_id, user_id, issued_by, issue_date, due_date, renewal_count, status, notes)
             VALUES (:copy_id, :user_id, :issued_by, :issue_date, :due_date, 0, 'active', :notes)"
        );
        $insertLoan->execute([
            ':copy_id'    => $copyId,
            ':user_id'    => $memberId,
            ':issued_by'  => $staffId,
            ':issue_date' => $issueDate,
            ':due_date'   => $dueDate,
            ':notes'      => $notes !== '' ? $notes : null,
        ]);
        $loanId = (int) $pdo->lastInsertId();

        $updateCopy = $pdo->prepare("UPDATE book_copies SET status = 'on_loan' WHERE id = :id");
        $updateCopy->execute([':id' => $copyId]);

        log_audit(
            $pdo,
            $staffId,
            'loan_issued',
            'loan',
            $loanId,
            sprintf('Issued copy %s ("%s") to %s. Due: %s.', $copy['accession_number'], $copy['title'], $member['full_name'], $dueDate)
        );

        $pdo->commit();
        return [
            'ok'      => true,
            'message' => sprintf('Issued "%s" (Copy %s) to %s. Due on %s.', $copy['title'], $copy['accession_number'], $member['full_name'], format_date($dueDate)),
            'loan_id' => $loanId,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BookShelf issue_book_copy error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'An unexpected error occurred while issuing the book.'];
    }
}

/**
 * Record the return of an active/overdue loan and assess overdue fines if applicable.
 *
 * @return array{ok: bool, message: string}
 */
function return_book_copy(PDO $pdo, int $loanId, int $staffId, string $conditionStatus = 'good', ?string $notes = null): array
{
    $allowedConditions = ['good', 'fair', 'damaged'];
    if (!in_array($conditionStatus, $allowedConditions, true)) {
        $conditionStatus = 'good';
    }

    $settings = get_library_settings($pdo);
    $finePerDay = (float) $settings['fine_per_day'];

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT l.*, bc.accession_number, bc.book_id, b.title, u.full_name AS member_name
             FROM loans l
             INNER JOIN book_copies bc ON bc.id = l.copy_id
             INNER JOIN books b ON b.id = bc.book_id
             INNER JOIN users u ON u.id = l.user_id
             WHERE l.id = :id
             FOR UPDATE"
        );
        $stmt->execute([':id' => $loanId]);
        $loan = $stmt->fetch();

        if (!$loan || $loan['status'] === 'returned') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This loan is either missing or already returned.'];
        }

        $returnDate = date('Y-m-d');
        $overdueDays = calculate_overdue_days($loan['due_date'], $returnDate);
        $fineAmount = round($overdueDays * $finePerDay, 2);

        $updateLoan = $pdo->prepare(
            "UPDATE loans
             SET return_date = :return_date, returned_to = :returned_to, status = 'returned',
                 notes = COALESCE(:notes, notes)
             WHERE id = :id"
        );
        $updateLoan->execute([
            ':return_date' => $returnDate,
            ':returned_to' => $staffId,
            ':notes'       => $notes !== '' ? $notes : null,
            ':id'          => $loanId,
        ]);

        // Set copy back to available unless marked damaged (goes to maintenance)
        $newCopyStatus = ($conditionStatus === 'damaged') ? 'maintenance' : 'available';
        $updateCopy = $pdo->prepare(
            'UPDATE book_copies SET status = :status, condition_status = :cond WHERE id = :id'
        );
        $updateCopy->execute([
            ':status' => $newCopyStatus,
            ':cond'   => $conditionStatus,
            ':id'     => (int) $loan['copy_id'],
        ]);

        if ($fineAmount > 0) {
            $fineStmt = $pdo->prepare(
                "INSERT INTO fines (loan_id, user_id, amount, status, notes)
                 VALUES (:loan_id, :user_id, :amount, 'unpaid', :notes)"
            );
            $fineStmt->execute([
                ':loan_id' => $loanId,
                ':user_id' => (int) $loan['user_id'],
                ':amount'  => number_format($fineAmount, 2, '.', ''),
                ':notes'   => sprintf('Overdue by %d day(s) at $%s/day.', $overdueDays, number_format($finePerDay, 2)),
            ]);
        }

        // Check if there are pending reservations waiting for this title
        $pendingStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM reservations WHERE book_id = :book_id AND status = 'pending'"
        );
        $pendingStmt->execute([':book_id' => (int) $loan['book_id']]);
        $pendingCount = (int) $pendingStmt->fetchColumn();

        log_audit(
            $pdo,
            $staffId,
            'loan_returned',
            'loan',
            $loanId,
            sprintf('Returned copy %s ("%s") from %s.%s', $loan['accession_number'], $loan['title'], $loan['member_name'], $fineAmount > 0 ? ' Fine assessed: $' . number_format($fineAmount, 2) : '')
        );

        $pdo->commit();

        $msg = sprintf('Recorded return of "%s" (Copy %s).', $loan['title'], $loan['accession_number']);
        if ($fineAmount > 0) {
            $msg .= sprintf(' Overdue fine of $%s (%d day(s)) was assessed.', number_format($fineAmount, 2), $overdueDays);
        }
        if ($pendingCount > 0 && $newCopyStatus === 'available') {
            $msg .= sprintf(' Note: %d pending reservation(s) exist for this title — review Reservations to hold a copy.', $pendingCount);
        }
        return ['ok' => true, 'message' => $msg];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BookShelf return_book_copy error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'An unexpected error occurred while recording the return.'];
    }
}

/**
 * Renew an eligible loan according to configured library rules.
 *
 * @return array{ok: bool, message: string}
 */
function renew_loan(PDO $pdo, int $loanId, int $actorUserId, bool $isStaff = false): array
{
    $settings = get_library_settings($pdo);
    $loanDays = (int) $settings['loan_days'];
    $maxRenewals = (int) $settings['max_renewals'];

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT l.*, bc.book_id, bc.accession_number, b.title, u.status AS member_status
             FROM loans l
             INNER JOIN book_copies bc ON bc.id = l.copy_id
             INNER JOIN books b ON b.id = bc.book_id
             INNER JOIN users u ON u.id = l.user_id
             WHERE l.id = :id
             FOR UPDATE"
        );
        $stmt->execute([':id' => $loanId]);
        $loan = $stmt->fetch();

        if (!$loan) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Loan record not found.'];
        }
        if (!$isStaff && (int) $loan['user_id'] !== $actorUserId) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'You can only renew your own loans.'];
        }
        if ($loan['member_status'] !== 'active') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Suspended member accounts cannot renew loans.'];
        }
        if ($loan['status'] === 'returned') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Returned loans cannot be renewed.'];
        }
        if ($loan['status'] === 'overdue' || $loan['due_date'] < date('Y-m-d')) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Overdue loans cannot be renewed. Please return the book and settle any overdue fine.'];
        }
        if ((int) $loan['renewal_count'] >= $maxRenewals) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Maximum renewal limit (' . $maxRenewals . ') reached for this loan.'];
        }

        // Check if another member has a pending reservation for this book
        $resStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM reservations WHERE book_id = :book_id AND status = 'pending'"
        );
        $resStmt->execute([':book_id' => (int) $loan['book_id']]);
        if ((int) $resStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This book cannot be renewed because another member has reserved it.'];
        }

        // Block renewal if member has unpaid fines
        $fineStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM fines WHERE user_id = :uid AND status = 'unpaid'"
        );
        $fineStmt->execute([':uid' => (int) $loan['user_id']]);
        if ((int) $fineStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Loans cannot be renewed while the member has unpaid fines.'];
        }

        $newDueDate = date('Y-m-d', strtotime($loan['due_date'] . ' +' . $loanDays . ' days'));
        $updateStmt = $pdo->prepare(
            'UPDATE loans SET due_date = :due_date, renewal_count = renewal_count + 1 WHERE id = :id'
        );
        $updateStmt->execute([
            ':due_date' => $newDueDate,
            ':id'       => $loanId,
        ]);

        log_audit(
            $pdo,
            $actorUserId,
            'loan_renewed',
            'loan',
            $loanId,
            sprintf('Renewed copy %s ("%s"). New due date: %s.', $loan['accession_number'], $loan['title'], $newDueDate)
        );

        $pdo->commit();
        return [
            'ok'      => true,
            'message' => sprintf('Loan renewed for "%s". New due date is %s.', $loan['title'], format_date($newDueDate)),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BookShelf renew_loan error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to renew loan right now.'];
    }
}

/**
 * Place a reservation for a member when no physical copies are available.
 *
 * @return array{ok: bool, message: string}
 */
function place_reservation(PDO $pdo, int $bookId, int $memberId): array
{
    $bookStmt = $pdo->prepare('SELECT id, title, is_active FROM books WHERE id = :id LIMIT 1');
    $bookStmt->execute([':id' => $bookId]);
    $book = $bookStmt->fetch();

    if (!$book || (int) $book['is_active'] !== 1) {
        return ['ok' => false, 'message' => 'This book is not available for reservation.'];
    }

    // Check available copy count
    $availStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM book_copies WHERE book_id = :book_id AND status = 'available'"
    );
    $availStmt->execute([':book_id' => $bookId]);
    if ((int) $availStmt->fetchColumn() > 0) {
        return ['ok' => false, 'message' => 'Copies are currently available on the shelf. Please borrow a copy directly at the circulation desk.'];
    }

    // Check if member already has an active loan on this title
    $loanStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM loans l
         INNER JOIN book_copies bc ON bc.id = l.copy_id
         WHERE l.user_id = :uid AND bc.book_id = :book_id AND l.status IN ('active', 'overdue')"
    );
    $loanStmt->execute([':uid' => $memberId, ':book_id' => $bookId]);
    if ((int) $loanStmt->fetchColumn() > 0) {
        return ['ok' => false, 'message' => 'You already have a copy of this book on loan.'];
    }

    // Check if member already has an active reservation on this title
    $resStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations
         WHERE user_id = :uid AND book_id = :book_id AND status IN ('pending', 'ready')"
    );
    $resStmt->execute([':uid' => $memberId, ':book_id' => $bookId]);
    if ((int) $resStmt->fetchColumn() > 0) {
        return ['ok' => false, 'message' => 'You already have an active reservation for this book.'];
    }

    $insertStmt = $pdo->prepare(
        "INSERT INTO reservations (book_id, user_id, status) VALUES (:book_id, :uid, 'pending')"
    );
    $insertStmt->execute([':book_id' => $bookId, ':uid' => $memberId]);
    $resId = (int) $pdo->lastInsertId();

    log_audit($pdo, $memberId, 'reservation_placed', 'reservation', $resId, 'Reserved "' . $book['title'] . '".');

    return ['ok' => true, 'message' => 'Reservation placed for "' . $book['title'] . '". You will see its status update when a copy is ready for collection.'];
}

/**
 * Mark a pending reservation as ready for collection by assigning an available physical copy.
 *
 * @return array{ok: bool, message: string}
 */
function mark_reservation_ready(PDO $pdo, int $reservationId, int $copyId, int $staffId): array
{
    $settings = get_library_settings($pdo);
    $holdDays = (int) $settings['reservation_hold_days'];

    $pdo->beginTransaction();
    try {
        $resStmt = $pdo->prepare(
            "SELECT r.*, b.title, u.full_name AS member_name
             FROM reservations r
             INNER JOIN books b ON b.id = r.book_id
             INNER JOIN users u ON u.id = r.user_id
             WHERE r.id = :id
             FOR UPDATE"
        );
        $resStmt->execute([':id' => $reservationId]);
        $res = $resStmt->fetch();

        if (!$res || $res['status'] !== 'pending') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Only pending reservations can be marked ready for collection.'];
        }

        $copyStmt = $pdo->prepare(
            "SELECT * FROM book_copies WHERE id = :id AND book_id = :book_id FOR UPDATE"
        );
        $copyStmt->execute([':id' => $copyId, ':book_id' => (int) $res['book_id']]);
        $copy = $copyStmt->fetch();

        if (!$copy || $copy['status'] !== 'available') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Please select an available copy of this book to hold for the member.'];
        }

        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $holdDays . ' days'));

        $updCopy = $pdo->prepare("UPDATE book_copies SET status = 'reserved' WHERE id = :id");
        $updCopy->execute([':id' => $copyId]);

        $updRes = $pdo->prepare(
            "UPDATE reservations
             SET status = 'ready', copy_id = :copy_id, ready_at = NOW(), expires_at = :expires_at
             WHERE id = :id"
        );
        $updRes->execute([
            ':copy_id'    => $copyId,
            ':expires_at' => $expiresAt,
            ':id'         => $reservationId,
        ]);

        log_audit(
            $pdo,
            $staffId,
            'reservation_ready',
            'reservation',
            $reservationId,
            sprintf('Marked reservation #%d ("%s") ready for %s using copy %s.', $reservationId, $res['title'], $res['member_name'], $copy['accession_number'])
        );

        $pdo->commit();
        return [
            'ok'      => true,
            'message' => sprintf('Copy %s held for %s until %s.', $copy['accession_number'], $res['member_name'], format_date($expiresAt)),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BookShelf mark_reservation_ready error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not mark reservation as ready.'];
    }
}

/**
 * Fulfill a 'ready' reservation by issuing the held copy to the member.
 *
 * @return array{ok: bool, message: string}
 */
function fulfill_reservation(PDO $pdo, int $reservationId, int $staffId): array
{
    $settings = get_library_settings($pdo);
    $loanDays = (int) $settings['loan_days'];
    $maxLoans = (int) $settings['max_loans_per_member'];

    $pdo->beginTransaction();
    try {
        $resStmt = $pdo->prepare(
            "SELECT r.*, b.title, u.full_name AS member_name, u.status AS member_status, bc.accession_number, bc.status AS copy_status
             FROM reservations r
             INNER JOIN books b ON b.id = r.book_id
             INNER JOIN users u ON u.id = r.user_id
             LEFT JOIN book_copies bc ON bc.id = r.copy_id
             WHERE r.id = :id
             FOR UPDATE"
        );
        $resStmt->execute([':id' => $reservationId]);
        $res = $resStmt->fetch();

        if (!$res || $res['status'] !== 'ready' || empty($res['copy_id'])) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This reservation is not ready for collection.'];
        }
        if ($res['member_status'] !== 'active') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Member account is suspended and cannot borrow books.'];
        }
        if ($res['copy_status'] !== 'reserved') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Held copy is no longer in reserved status.'];
        }

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM loans WHERE user_id = :uid AND status IN ('active', 'overdue')"
        );
        $countStmt->execute([':uid' => (int) $res['user_id']]);
        if ((int) $countStmt->fetchColumn() >= $maxLoans) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Member has reached the maximum active loan limit (' . $maxLoans . ').'];
        }

        $issueDate = date('Y-m-d');
        $dueDate = date('Y-m-d', strtotime('+' . $loanDays . ' days'));

        $insertLoan = $pdo->prepare(
            "INSERT INTO loans (copy_id, user_id, issued_by, issue_date, due_date, renewal_count, status, notes)
             VALUES (:copy_id, :user_id, :issued_by, :issue_date, :due_date, 0, 'active', 'Fulfilled from reservation')"
        );
        $insertLoan->execute([
            ':copy_id'    => (int) $res['copy_id'],
            ':user_id'    => (int) $res['user_id'],
            ':issued_by'  => $staffId,
            ':issue_date' => $issueDate,
            ':due_date'   => $dueDate,
        ]);
        $loanId = (int) $pdo->lastInsertId();

        $pdo->prepare("UPDATE book_copies SET status = 'on_loan' WHERE id = :id")
            ->execute([':id' => (int) $res['copy_id']]);

        $pdo->prepare("UPDATE reservations SET status = 'fulfilled', fulfilled_at = NOW() WHERE id = :id")
            ->execute([':id' => $reservationId]);

        log_audit(
            $pdo,
            $staffId,
            'reservation_fulfilled',
            'loan',
            $loanId,
            sprintf('Fulfilled reservation #%d: issued copy %s ("%s") to %s.', $reservationId, $res['accession_number'], $res['title'], $res['member_name'])
        );

        $pdo->commit();
        return ['ok' => true, 'message' => sprintf('Issued reserved copy %s to %s. Due %s.', $res['accession_number'], $res['member_name'], format_date($dueDate))];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BookShelf fulfill_reservation error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not fulfill reservation.'];
    }
}

/**
 * Cancel a pending or ready reservation and release any held copy.
 *
 * @return array{ok: bool, message: string}
 */
function cancel_reservation(PDO $pdo, int $reservationId, int $actorId, bool $isStaff = false): array
{
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT r.*, b.title FROM reservations r
             INNER JOIN books b ON b.id = r.book_id
             WHERE r.id = :id FOR UPDATE"
        );
        $stmt->execute([':id' => $reservationId]);
        $res = $stmt->fetch();

        if (!$res) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Reservation not found.'];
        }
        if (!$isStaff && (int) $res['user_id'] !== $actorId) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'You can only cancel your own reservations.'];
        }
        if (!in_array($res['status'], ['pending', 'ready'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Only pending or ready reservations can be cancelled.'];
        }

        $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = :id")
            ->execute([':id' => $reservationId]);

        if (!empty($res['copy_id'])) {
            $pdo->prepare("UPDATE book_copies SET status = 'available' WHERE id = :copy_id AND status = 'reserved'")
                ->execute([':copy_id' => (int) $res['copy_id']]);
        }

        log_audit($pdo, $actorId, 'reservation_cancelled', 'reservation', $reservationId, 'Cancelled reservation for "' . $res['title'] . '".');

        $pdo->commit();
        return ['ok' => true, 'message' => 'Reservation cancelled.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BookShelf cancel_reservation error: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to cancel reservation.'];
    }
}
