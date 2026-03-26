<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__ . '/mail/PHPMailer/mail_helper.php';

$students = [];
$paymentHistory = [];
$selectedStudent = null;
$selectedPayment = null;
$error = '';
$lastEmailError = '';
$successMessage = $_SESSION['pay_tuition_success'] ?? '';
$warningMessage = $_SESSION['pay_tuition_warning'] ?? '';
unset($_SESSION['pay_tuition_success'], $_SESSION['pay_tuition_warning']);

$tuitionMap = [
    'Toddler' => 63340.00,
    'Casa' => 69732.00,
    'Brave' => 79226.00,
    'Kindergarten' => 71612.00,
    'Grade 1' => 72740.00,
    'Grade 2' => 72740.00,
    'Grade 3' => 74240.00,
];

function format_name(array $row): string
{
    $m = trim((string)($row['learner_mname'] ?? ''));
    $mi = $m !== '' ? strtoupper(mb_substr($m, 0, 1)) . '.' : '';
    $full = trim(
        ($row['learner_lname'] ?? '') . ', ' .
        ($row['learner_fname'] ?? '') . ' ' . $mi
    );

    return trim(preg_replace('/\s+/', ' ', $full), ' ,');
}

function format_money(float $amount): string
{
    return 'PHP ' . number_format($amount, 2);
}

function normalize_amount(string $amount): float
{
    $cleaned = preg_replace('/[^0-9.\-]/', '', $amount);
    return is_numeric($cleaned) ? (float)$cleaned : 0.0;
}

function get_student(mysqli $conn, string $studentId): ?array
{
    $stmt = $conn->prepare(
        "SELECT id, student_id, learner_lname, learner_fname, learner_mname, grade_level, school_year, email
         FROM enrollments
         WHERE student_id = ?
         LIMIT 1"
    );
    $stmt->bind_param('s', $studentId);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    return $student;
}

function get_total_paid(mysqli $conn, string $studentId): float
{
    $stmt = $conn->prepare("SELECT COALESCE(SUM(amount_paid), 0) AS total_paid FROM tuition_payments WHERE student_id = ?");
    $stmt->bind_param('s', $studentId);
    $stmt->execute();
    $total = (float)($stmt->get_result()->fetch_assoc()['total_paid'] ?? 0);
    $stmt->close();

    return $total;
}

function send_receipt_email(array $student, array $payment): bool
{
    global $lastEmailError;

    $to = trim((string)($student['email'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $lastEmailError = 'This student does not have a valid enrollment email address.';
        return false;
    }

    $studentName = format_name($student);
    $receiptNo = trim((string)($payment['receipt_no'] ?? '')) !== '' ? (string)$payment['receipt_no'] : 'N/A';
    $subject = 'SMARTENROLL Tuition Receipt - ' . ($student['student_id'] ?? '');
    $html = '
    <html>
    <body style="margin:0;padding:24px;background:#f5f7fb;font-family:Arial,sans-serif;color:#1f2937;">
        <div style="max-width:720px;margin:0 auto;background:#ffffff;border-radius:18px;overflow:hidden;border:1px solid #e5e7eb;">
            <div style="padding:24px 28px;background:linear-gradient(135deg,#19325a,#1e88e5);color:#ffffff;">
                <h2 style="margin:0 0 8px;">Tuition Payment Receipt</h2>
                <p style="margin:0;font-size:14px;opacity:.92;">This receipt was sent to the email entered on the enrollment form.</p>
            </div>
            <div style="padding:28px;">
                <p style="margin-top:0;">Good day,</p>
                <p>This is your payment receipt for <strong>' . htmlspecialchars($studentName) . '</strong>.</p>
                <table style="width:100%;border-collapse:collapse;margin:18px 0;">
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Student ID</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars((string)($student['student_id'] ?? '')) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Student Name</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars($studentName) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Grade Level</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars((string)($student['grade_level'] ?? '')) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">School Year</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars((string)($student['school_year'] ?? '')) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Payment Date</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars((string)($payment['payment_date'] ?? '')) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Receipt No.</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars($receiptNo) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Tuition Fee</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars(format_money((float)($payment['tuition_fee'] ?? 0))) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Amount Paid</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars(format_money((float)($payment['amount_paid'] ?? 0))) . '</td></tr>
                    <tr><td style="padding:10px;border:1px solid #e5e7eb;background:#f8fafc;">Remaining Balance</td><td style="padding:10px;border:1px solid #e5e7eb;">' . htmlspecialchars(format_money((float)($payment['balance_after'] ?? 0))) . '</td></tr>
                </table>
                <p style="margin-bottom:0;">Thank you.<br>SMARTENROLL / Adreo Montessori Inc.</p>
            </div>
        </div>
    </body>
    </html>';

    $text = implode("\r\n", [
        'Tuition Payment Receipt',
        '',
        'Student ID: ' . ($student['student_id'] ?? ''),
        'Student Name: ' . $studentName,
        'Grade Level: ' . ($student['grade_level'] ?? ''),
        'School Year: ' . ($student['school_year'] ?? ''),
        'Payment Date: ' . ($payment['payment_date'] ?? ''),
        'Receipt No.: ' . $receiptNo,
        'Tuition Fee: ' . format_money((float)($payment['tuition_fee'] ?? 0)),
        'Amount Paid: ' . format_money((float)($payment['amount_paid'] ?? 0)),
        'Remaining Balance: ' . format_money((float)($payment['balance_after'] ?? 0)),
        '',
        'SMARTENROLL / Adreo Montessori Inc.',
    ]);

    return smtp_send_mail($to, $subject, $html, $text, $lastEmailError);
}

try {
    $conn = new mysqli('127.0.0.1', 'root', '', 'smartenroll');
    $conn->set_charset('utf8mb4');

    $conn->query(
        "CREATE TABLE IF NOT EXISTS tuition_payments (
            id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
            enrollment_id INT NOT NULL,
            student_id VARCHAR(100) NOT NULL,
            email VARCHAR(255) DEFAULT '',
            school_year VARCHAR(100) DEFAULT '',
            grade_level VARCHAR(100) DEFAULT '',
            payment_date DATE NOT NULL,
            amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            tuition_fee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            balance_after DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            receipt_no VARCHAR(100) DEFAULT '',
            payment_note VARCHAR(255) DEFAULT '',
            email_sent TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_student_id (student_id),
            KEY idx_enrollment_id (enrollment_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = trim((string)($_POST['action'] ?? 'save_payment'));
        $selectedId = trim((string)($_POST['student_id'] ?? ''));

        if ($selectedId === '') {
            throw new RuntimeException('Please select a student first.');
        }

        $selectedStudent = get_student($conn, $selectedId);
        if (!$selectedStudent) {
            throw new RuntimeException('The selected student could not be found.');
        }

        if ($action === 'save_payment') {
            $paymentDate = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $receiptNo = trim((string)($_POST['receipt_no'] ?? ''));
            $paymentNote = trim((string)($_POST['payment_note'] ?? ''));
            $amountPaid = normalize_amount((string)($_POST['amount_paid'] ?? ''));
            $gradeLevel = trim((string)($selectedStudent['grade_level'] ?? ''));

            if (!array_key_exists($gradeLevel, $tuitionMap)) {
                throw new RuntimeException('No tuition fee is configured yet for this grade level.');
            }

            if ($amountPaid <= 0) {
                throw new RuntimeException('Please enter a valid payment amount.');
            }

            $paymentDateTime = DateTime::createFromFormat('Y-m-d', $paymentDate);
            if (!$paymentDateTime || $paymentDateTime->format('Y-m-d') !== $paymentDate) {
                throw new RuntimeException('Please enter a valid payment date.');
            }

            $tuitionFee = (float)$tuitionMap[$gradeLevel];
            $totalPaidBefore = get_total_paid($conn, $selectedId);
            $remainingBefore = max($tuitionFee - $totalPaidBefore, 0);

            if ($remainingBefore <= 0) {
                throw new RuntimeException('This student already has a fully paid tuition balance.');
            }

            if ($amountPaid > $remainingBefore) {
                throw new RuntimeException('The amount entered is greater than the remaining balance.');
            }

            $balanceAfter = max($remainingBefore - $amountPaid, 0);
            $emailValue = trim((string)($selectedStudent['email'] ?? ''));

            $insertStmt = $conn->prepare(
                "INSERT INTO tuition_payments (
                    enrollment_id, student_id, email, school_year, grade_level, payment_date,
                    amount_paid, tuition_fee, balance_after, receipt_no, payment_note, email_sent
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)"
            );
            $insertStmt->bind_param(
                'isssssdddss',
                $selectedStudent['id'],
                $selectedStudent['student_id'],
                $emailValue,
                $selectedStudent['school_year'],
                $selectedStudent['grade_level'],
                $paymentDate,
                $amountPaid,
                $tuitionFee,
                $balanceAfter,
                $receiptNo,
                $paymentNote
            );
            $insertStmt->execute();
            $newPaymentId = (int)$insertStmt->insert_id;
            $insertStmt->close();

            $_SESSION['pay_tuition_success'] = 'Payment saved. You can now send the receipt to ' . ($emailValue !== '' ? $emailValue : 'the registered enrollment email') . '.';
            if (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['pay_tuition_warning'] = 'The student has no valid email in the enrollment form, so the receipt cannot be sent yet.';
            }

            header('Location: pay_tuition.php?student_id=' . urlencode($selectedId) . '&payment_id=' . $newPaymentId);
            exit;
        }

        if ($action === 'send_receipt') {
            $paymentId = (int)($_POST['payment_id'] ?? 0);
            if ($paymentId <= 0) {
                throw new RuntimeException('No saved payment receipt was selected.');
            }

            $paymentStmt = $conn->prepare(
                "SELECT id, student_id, payment_date, amount_paid, tuition_fee, balance_after, receipt_no, payment_note, email_sent
                 FROM tuition_payments
                 WHERE id = ? AND student_id = ?
                 LIMIT 1"
            );
            $paymentStmt->bind_param('is', $paymentId, $selectedId);
            $paymentStmt->execute();
            $payment = $paymentStmt->get_result()->fetch_assoc();
            $paymentStmt->close();

            if (!$payment) {
                throw new RuntimeException('The selected receipt could not be found.');
            }

            $studentEmail = trim((string)($selectedStudent['email'] ?? ''));
            if (!filter_var($studentEmail, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('This student does not have a valid email saved in the enrollment form.');
            }

            $sent = send_receipt_email($selectedStudent, $payment);
            if (!$sent) {
                throw new RuntimeException($lastEmailError ?: 'The receipt email could not be sent from this server.');
            }

            $updateStmt = $conn->prepare("UPDATE tuition_payments SET email_sent = 1, email = ? WHERE id = ?");
            $updateStmt->bind_param('si', $studentEmail, $paymentId);
            $updateStmt->execute();
            $updateStmt->close();

            $_SESSION['pay_tuition_success'] = 'Receipt sent to ' . $studentEmail . '.';
            header('Location: pay_tuition.php?student_id=' . urlencode($selectedId) . '&payment_id=' . $paymentId);
            exit;
        }
    }

    $result = $conn->query(
        "SELECT id, student_id, learner_lname, learner_fname, learner_mname, grade_level, school_year, email
         FROM enrollments
         ORDER BY id DESC"
    );
    while ($row = $result->fetch_assoc()) {
        $students[] = $row;
    }

    $selectedId = trim((string)($_GET['student_id'] ?? ''));
    $selectedPaymentId = (int)($_GET['payment_id'] ?? 0);
    if ($selectedId !== '') {
        $selectedStudent = get_student($conn, $selectedId);

        if ($selectedStudent) {
            $historyStmt = $conn->prepare(
                "SELECT id, payment_date, amount_paid, tuition_fee, balance_after, receipt_no, payment_note, email_sent, created_at
                 FROM tuition_payments
                 WHERE student_id = ?
                 ORDER BY payment_date DESC, id DESC"
            );
            $historyStmt->bind_param('s', $selectedId);
            $historyStmt->execute();
            $historyResult = $historyStmt->get_result();
            while ($historyRow = $historyResult->fetch_assoc()) {
                $paymentHistory[] = $historyRow;
                if (($selectedPaymentId > 0 && (int)$historyRow['id'] === $selectedPaymentId) || ($selectedPaymentId <= 0 && $selectedPayment === null)) {
                    $selectedPayment = $historyRow;
                }
            }
            $historyStmt->close();
        }
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$selectedGradeLevel = $selectedStudent['grade_level'] ?? '';
$selectedTuitionFee = $selectedStudent && array_key_exists($selectedGradeLevel, $tuitionMap)
    ? (float)$tuitionMap[$selectedGradeLevel]
    : 0.0;
$totalPaid = 0.0;
foreach ($paymentHistory as $historyRow) {
    $totalPaid += (float)($historyRow['amount_paid'] ?? 0);
}
$remainingBalance = max($selectedTuitionFee - $totalPaid, 0);
$studentName = $selectedStudent ? format_name($selectedStudent) : '';
$studentEmail = trim((string)($selectedStudent['email'] ?? ''));
$defaultPayAmount = $remainingBalance > 0 ? number_format($remainingBalance, 2, '.', '') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>SMARTENROLL | Pay Tuition</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/pay_tuition.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="dashboard-page dashboard-white-page">
<main class="dashboard-main">
    <div class="dashboard-header tuition-header">
        <div class="student-header-left">
            <a href="dashboard.php" class="dashboard-link back-left"><i class="fa-solid fa-arrow-left"></i></a>
            <div class="student-header-title">
                <h1>Pay Tuition</h1>
                <p>Save a student's payment, show what they will pay, and send the receipt to the email entered in the enrollment form.</p>
            </div>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="pay-alert error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($successMessage): ?>
        <div class="pay-alert success"><?php echo htmlspecialchars($successMessage); ?></div>
    <?php endif; ?>
    <?php if ($warningMessage): ?>
        <div class="pay-alert info"><?php echo htmlspecialchars($warningMessage); ?></div>
    <?php endif; ?>

    <section class="pay-layout">
        <aside class="pay-panel student-panel">
            <div class="panel-top student-panel-top">
                <div>
                    <h2>Choose Student</h2>
                    <p>Click one student, then enter how much they want to pay.</p>
                </div>
                <label class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input id="studentSearch" type="text" placeholder="Search student, grade, or email">
                </label>
            </div>

            <div class="student-card-list" id="payStudentList">
                <?php foreach ($students as $student): ?>
                    <?php
                        $fullName = format_name($student) ?: 'N/A';
                        $isSelected = $selectedStudent && $selectedStudent['student_id'] === $student['student_id'];
                    ?>
                    <a
                        class="student-pick-card<?php echo $isSelected ? ' active' : ''; ?>"
                        href="pay_tuition.php?student_id=<?php echo urlencode((string)$student['student_id']); ?>"
                        data-search="<?php echo htmlspecialchars(strtolower(implode(' ', [
                            (string)($student['student_id'] ?? ''),
                            $fullName,
                            (string)($student['grade_level'] ?? ''),
                            (string)($student['email'] ?? '')
                        ]))); ?>"
                    >
                        <div class="student-pick-main">
                            <strong><?php echo htmlspecialchars($fullName); ?></strong>
                            <span><?php echo htmlspecialchars((string)($student['student_id'] ?? '')); ?></span>
                        </div>
                        <div class="student-pick-meta">
                            <span><?php echo htmlspecialchars((string)($student['grade_level'] ?? 'N/A')); ?></span>
                            <small><?php echo htmlspecialchars((string)($student['email'] ?? 'No email')); ?></small>
                        </div>
                        <div class="student-pick-action">
                            <?php echo $isSelected ? 'Selected' : 'Choose'; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>

        <section class="pay-panel detail-panel">
            <?php if (!$selectedStudent): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-hand-pointer"></i>
                    <h2>Select a Student</h2>
                    <p>After you click a student on the left, this page will open that student's tuition details and payment form.</p>
                </div>
            <?php else: ?>
                <div class="selected-student-banner">
                    <div class="selected-student-copy">
                        <span class="eyebrow">Selected Student</span>
                        <h2><?php echo htmlspecialchars($studentName); ?></h2>
                        <p><?php echo htmlspecialchars((string)$selectedStudent['student_id']); ?> | <?php echo htmlspecialchars((string)$selectedStudent['grade_level']); ?> | <?php echo htmlspecialchars((string)($selectedStudent['school_year'] ?: 'N/A')); ?></p>
                    </div>
                    <div class="selected-student-email">
                        <span>Receipt Email</span>
                        <strong><?php echo htmlspecialchars($studentEmail !== '' ? $studentEmail : 'No email saved on enrollment form'); ?></strong>
                    </div>
                </div>

                <div class="summary-grid">
                    <div class="summary-card">
                        <span>Total Tuition</span>
                        <strong><?php echo htmlspecialchars(format_money($selectedTuitionFee)); ?></strong>
                    </div>
                    <div class="summary-card">
                        <span>Total Paid</span>
                        <strong><?php echo htmlspecialchars(format_money($totalPaid)); ?></strong>
                    </div>
                    <div class="summary-card accent">
                        <span>Remaining Balance</span>
                        <strong id="remainingBalanceDisplay"><?php echo htmlspecialchars(format_money($remainingBalance)); ?></strong>
                    </div>
                    <div class="summary-card">
                        <span>Email Status</span>
                        <strong><?php echo filter_var($studentEmail, FILTER_VALIDATE_EMAIL) ? 'Can send receipt' : 'Invalid student email'; ?></strong>
                    </div>
                </div>

                <div class="two-col">
                    <div class="card-block">
                        <div class="block-head">
                            <h3>Add Payment</h3>
                            <p>Choose how much this student wants to pay now.</p>
                        </div>

                        <form class="payment-form" method="post" action="pay_tuition.php">
                            <input type="hidden" name="action" value="save_payment">
                            <input type="hidden" name="student_id" value="<?php echo htmlspecialchars((string)$selectedStudent['student_id']); ?>">

                            <div class="form-grid">
                                <label>
                                    Payment Date
                                    <input type="date" name="payment_date" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>" required>
                                </label>
                                <label>
                                    Receipt No.
                                    <input type="text" name="receipt_no" placeholder="Official receipt number">
                                </label>
                                <label>
                                    Amount to Pay
                                    <input type="number" step="0.01" min="0.01" max="<?php echo htmlspecialchars(number_format($remainingBalance, 2, '.', '')); ?>" name="amount_paid" id="amountToPay" value="<?php echo htmlspecialchars($defaultPayAmount); ?>" required>
                                </label>
                                <label>
                                    Student Email
                                    <input type="text" value="<?php echo htmlspecialchars($studentEmail !== '' ? $studentEmail : 'No email saved'); ?>" readonly>
                                </label>
                            </div>

                            <label>
                                Payment Note
                                <textarea name="payment_note" rows="3" placeholder="Optional note to include in records"></textarea>
                            </label>

                            <div class="amount-preview">
                                <div><span>Current Balance</span><strong><?php echo htmlspecialchars(format_money($remainingBalance)); ?></strong></div>
                                <div><span>This Payment</span><strong id="paymentPreview"><?php echo htmlspecialchars(format_money((float)$defaultPayAmount)); ?></strong></div>
                                <div><span>Balance After Payment</span><strong id="balanceAfterPreview"><?php echo htmlspecialchars(format_money(max($remainingBalance - (float)$defaultPayAmount, 0))); ?></strong></div>
                            </div>

                            <div class="form-actions">
                                <button type="submit" class="primary-btn">
                                    <i class="fa-solid fa-floppy-disk"></i>
                                    Save Payment
                                </button>
                                <a class="cancel-btn" href="pay_tuition.php?student_id=<?php echo urlencode((string)$selectedStudent['student_id']); ?>">
                                    <i class="fa-solid fa-xmark"></i>
                                    Cancel
                                </a>
                            </div>
                        </form>
                    </div>

                    <div class="card-block">
                        <div class="block-head">
                            <h3>Receipt Preview</h3>
                            <p>After saving the payment, send the receipt to the student's registered email.</p>
                        </div>

                        <?php if ($selectedPayment): ?>
                            <div class="receipt-preview">
                                <div class="receipt-row"><span>Student</span><strong><?php echo htmlspecialchars($studentName); ?></strong></div>
                                <div class="receipt-row"><span>Email</span><strong><?php echo htmlspecialchars($studentEmail !== '' ? $studentEmail : 'No email saved'); ?></strong></div>
                                <div class="receipt-row"><span>Payment Date</span><strong><?php echo htmlspecialchars((string)$selectedPayment['payment_date']); ?></strong></div>
                                <div class="receipt-row"><span>Receipt No.</span><strong><?php echo htmlspecialchars((string)($selectedPayment['receipt_no'] !== '' ? $selectedPayment['receipt_no'] : 'N/A')); ?></strong></div>
                                <div class="receipt-row"><span>Amount Paid</span><strong><?php echo htmlspecialchars(format_money((float)$selectedPayment['amount_paid'])); ?></strong></div>
                                <div class="receipt-row"><span>Remaining Balance</span><strong><?php echo htmlspecialchars(format_money((float)$selectedPayment['balance_after'])); ?></strong></div>
                            </div>

                            <form method="post" action="pay_tuition.php" class="receipt-send-form">
                                <input type="hidden" name="action" value="send_receipt">
                                <input type="hidden" name="student_id" value="<?php echo htmlspecialchars((string)$selectedStudent['student_id']); ?>">
                                <input type="hidden" name="payment_id" value="<?php echo (int)$selectedPayment['id']; ?>">
                                <button type="submit" class="secondary-btn" <?php echo filter_var($studentEmail, FILTER_VALIDATE_EMAIL) ? '' : 'disabled'; ?>>
                                    <i class="fa-solid fa-paper-plane"></i>
                                    Send Receipt to Email
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="receipt-empty">
                                <p>Save a payment first, then the receipt can be sent to the student's email.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card-block history-block">
                    <div class="block-head">
                        <h3>Saved Payments</h3>
                        <p>Each row can be used as the receipt you send by email.</p>
                    </div>

                    <div class="student-table-wrap">
                        <table class="student-table history-table">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Receipt</th>
                                    <th>Paid</th>
                                    <th>Balance After</th>
                                    <th>Email Status</th>
                                    <th>Send</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($paymentHistory)): ?>
                                    <tr>
                                        <td colspan="6">No payments saved yet.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($paymentHistory as $history): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars((string)$history['payment_date']); ?></td>
                                            <td><?php echo htmlspecialchars((string)($history['receipt_no'] !== '' ? $history['receipt_no'] : 'N/A')); ?></td>
                                            <td><?php echo htmlspecialchars(format_money((float)$history['amount_paid'])); ?></td>
                                            <td><?php echo htmlspecialchars(format_money((float)$history['balance_after'])); ?></td>
                                            <td>
                                                <span class="status-pill <?php echo (int)$history['email_sent'] === 1 ? 'sent' : 'pending'; ?>">
                                                    <?php echo (int)$history['email_sent'] === 1 ? 'Sent' : 'Not sent'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <form method="post" action="pay_tuition.php" class="table-send-form">
                                                    <input type="hidden" name="action" value="send_receipt">
                                                    <input type="hidden" name="student_id" value="<?php echo htmlspecialchars((string)$selectedStudent['student_id']); ?>">
                                                    <input type="hidden" name="payment_id" value="<?php echo (int)$history['id']; ?>">
                                                    <button type="submit" class="table-send-btn" <?php echo filter_var($studentEmail, FILTER_VALIDATE_EMAIL) ? '' : 'disabled'; ?>>
                                                        Send
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </section>
</main>

<script src="js/pay_tuition.js"></script>
</body>
</html>
