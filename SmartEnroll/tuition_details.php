<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$student = null;
$error = '';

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

try {
    $conn = new mysqli('127.0.0.1', 'root', '', 'smartenroll');
    $conn->set_charset('utf8mb4');

    $studentId = $_GET['student_id'] ?? '';
    if ($studentId === '') {
        throw new RuntimeException('Missing student ID.');
    }

    $stmt = $conn->prepare("SELECT student_id, learner_lname, learner_fname, learner_mname, grade_level, school_year, completion_date FROM enrollments WHERE student_id = ? LIMIT 1");
    $stmt->bind_param('s', $studentId);
    $stmt->execute();
    $result = $stmt->get_result();
    $student = $result->fetch_assoc();
    $stmt->close();

    if (!$student) {
        throw new RuntimeException('Student not found.');
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$studentName = $student ? format_name($student) : '';
$schoolYear = $student['school_year'] ?? '';
$completionDate = $student['completion_date'] ?? '';
$gradeLevel = $student['grade_level'] ?? '';

$tuitionMap = [
    'Toddler' => 63340,
    'Casa' => 69732,
    'Brave' => 79226,
    'Kindergarten' => 71612,
    'Grade 1' => 72740,
    'Grade 2' => 72740,
    'Grade 3' => 74240,
];

$overallBalance = array_key_exists($gradeLevel, $tuitionMap) ? $tuitionMap[$gradeLevel] : null;
$overallBalanceDisplay = $overallBalance !== null ? 'PHP ' . number_format($overallBalance, 2) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>SMARTENROLL | Tuition Details</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/tuition_details.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="dashboard-page dashboard-white-page">

<main class="dashboard-main">
    <div class="dashboard-header tuition-header tuition-header-bar">
        <div class="student-header-left">
            <a href="track_tuition.php" class="dashboard-link back-left"><i class="fa-solid fa-arrow-left"></i></a>
            <div class="student-header-title">
                <h1>Tuition Details</h1>
                <p>Payment profile for the selected student.</p>
            </div>
        </div>
        <button class="tuition-save-btn" type="button">Save</button>
    </div>

    <section class="tuition-section">
        <div class="tuition-card tuition-form-card">
            <?php if ($error): ?>
                <div class="student-error"><strong>Unable to load student.</strong> <?php echo htmlspecialchars($error); ?></div>
            <?php else: ?>
                <div class="tuition-form-header">
                    <div>
                        <label>Student Name</label>
                        <div class="tuition-header-value"><?php echo htmlspecialchars($studentName); ?></div>
                    </div>
                    <div class="tuition-grade">
                        <label>Grade Level</label>
                        <div class="tuition-header-value"><?php echo htmlspecialchars($student['grade_level'] ?? '—'); ?></div>
                    </div>
                </div>
                <div class="tuition-form-grid">
                    <div class="tuition-field">
                        <label>Customer/ID No.</label>
                        <input type="text" value="<?php echo htmlspecialchars($student['student_id'] ?? '—'); ?>">
                    </div>
                    <div class="tuition-field">
                        <label>Posting Date</label>
                        <input type="text" value="<?php echo htmlspecialchars($completionDate ?: date('Y-m-d')); ?>">
                    </div>
                    <div class="tuition-field">
                        <label>Mode of Payment</label>
                        <input type="text" value="">
                    </div>
                    <div class="tuition-field">
                        <label>Official Receipt No.</label>
                        <input type="text" value="">
                    </div>
                    <div class="tuition-field">
                        <label>Student Name</label>
                        <input type="text" value="<?php echo htmlspecialchars($studentName); ?>">
                    </div>
                    <div class="tuition-field">
                        <label>Acknowledgement Receipt No.</label>
                        <input type="text" value="">
                    </div>
                    <div class="tuition-field">
                        <label>School Year</label>
                        <input type="text" value="<?php echo htmlspecialchars($schoolYear ?: '—'); ?>">
                    </div>
                    <div class="tuition-field">
                        <label>Campus/Branch</label>
                        <input type="text" value="Adreo Montessori Incorporated">
                    </div>
                    <div class="tuition-field">
                        <label>Semester</label>
                        <input type="text" value="">
                    </div>
                    <div class="tuition-field">
                        <label>Teller/Cashier Name</label>                        <input type="text" value="adreomontessori@gmail.com">
                    </div>
                </div>

                <hr class="tuition-divider">

                <div class="tuition-form-grid tuition-balance-grid">
                    <div class="tuition-field">
                        <label>Get balances on date</label>
                        <input type="text" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>">
                    </div>
                    <div class="tuition-field">
                        <label>Overall Balance</label>
                        <input type="text" id="overallBalance" value="<?php echo htmlspecialchars($overallBalanceDisplay); ?>">
                    </div>
                    <div class="tuition-field tuition-spacer" aria-hidden="true"></div>
                    <div class="tuition-field">
                        <label>Balance After Payment</label>
                        <input type="text" id="balanceAfterPayment" value="">
                    </div>
                </div>

                <hr class="tuition-divider">

                <div class="tuition-form-grid tuition-balance-grid">
                    <div class="tuition-field">
                        <label>Paid Amount (PHP)</label>
                        <input type="text" id="paidAmount" value="">
                    </div>
                </div>

                <div class="tuition-history">
                    <h3>History of Payment</h3>
                    <div class="student-table-wrap">
                        <table class="student-table tuition-table">
                            <thead>
                                <tr>
                                    <th>Transaction Date</th><th>Overall Balance</th><th>Paid Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td></td><td></td><td>No payment history yet.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
</main>

<script src="js/tuition_details.js"></script></body>
</html>





















