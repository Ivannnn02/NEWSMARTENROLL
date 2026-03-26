const studentSearch = document.getElementById('studentSearch');
if (studentSearch) {
  studentSearch.addEventListener('input', () => {
    const query = studentSearch.value.toLowerCase();
    document.querySelectorAll('#payStudentList .student-pick-card').forEach((card) => {
      const haystack = (card.getAttribute('data-search') || '').toLowerCase();
      card.style.display = haystack.includes(query) ? '' : 'none';
    });
  });
}

const amountToPay = document.getElementById('amountToPay');
const paymentPreview = document.getElementById('paymentPreview');
const balanceAfterPreview = document.getElementById('balanceAfterPreview');
const remainingBalanceDisplay = document.getElementById('remainingBalanceDisplay');

function parsePHPMoney(text) {
  return parseFloat(String(text || '').replace(/[^0-9.\-]/g, '')) || 0;
}

function formatPHP(value) {
  return 'PHP ' + Number(value).toLocaleString('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

if (amountToPay && paymentPreview && balanceAfterPreview && remainingBalanceDisplay) {
  const currentBalance = parsePHPMoney(remainingBalanceDisplay.textContent);
  const syncPreview = () => {
    const pay = Math.max(parseFloat(amountToPay.value || '0') || 0, 0);
    const after = Math.max(currentBalance - pay, 0);
    paymentPreview.textContent = formatPHP(pay);
    balanceAfterPreview.textContent = formatPHP(after);
  };
  amountToPay.addEventListener('input', syncPreview);
  syncPreview();
}
