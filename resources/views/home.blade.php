<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Bakong Checkout</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            font-family: Arial, sans-serif;
            color: #17202a;
            background: #f3f5f7;
        }
        .checkout {
            width: min(100%, 420px);
            padding: 28px;
            border-radius: 18px;
            background: white;
            box-shadow: 0 18px 50px rgba(21, 31, 45, 0.12);
        }
        h1 { margin: 0 0 8px; font-size: 26px; }
        .subtitle { margin: 0 0 24px; color: #667085; }
        label { display: block; margin-bottom: 8px; font-weight: 700; }
        .amount-row { display: grid; grid-template-columns: 1fr 105px; gap: 10px; }
        input, select, button {
            width: 100%;
            min-height: 48px;
            border-radius: 10px;
            font: inherit;
        }
        input, select { border: 1px solid #d0d5dd; padding: 0 14px; background: white; }
        button {
            margin-top: 16px;
            border: 0;
            color: white;
            background: #d71920;
            font-weight: 700;
            cursor: pointer;
        }
        button:disabled { opacity: 0.65; cursor: wait; }
        #payment { display: none; margin-top: 24px; text-align: center; }
        #qr { display: inline-block; padding: 14px; border: 1px solid #eaecf0; border-radius: 12px; }
        #qr img, #qr canvas { display: block; max-width: 100%; }
        #reference { color: #667085; font-size: 14px; }
        #status { min-height: 24px; margin: 14px 0 0; font-weight: 700; }
        #receipt {
            display: none;
            margin-top: 24px;
            padding: 18px;
            border: 1px solid #a6f4c5;
            border-radius: 12px;
            background: #ecfdf3;
        }
        #receipt h2 { margin: 0 0 14px; color: #067647; font-size: 20px; }
        .receipt-row { display: flex; justify-content: space-between; gap: 16px; margin-top: 10px; }
        .receipt-label { color: #667085; }
        .receipt-value { text-align: right; font-weight: 700; overflow-wrap: anywhere; }
        .error { color: #b42318; }
        .success { color: #067647; }
    </style>
</head>
<body>
    <main class="checkout">
        <h1>Checkout</h1>
        <p class="subtitle">Pay securely with Bakong KHQR.</p>

        <form id="checkout-form">
            <label for="amount">Payment amount</label>
            <div class="amount-row">
                <input id="amount" name="amount" type="number" min="0.01" step="0.01" value="1.00" required>
                <select id="currency" name="currency">
                    <option value="USD">USD</option>
                    <option value="KHR">KHR</option>
                </select>
            </div>
            <button id="pay-button" type="submit">Pay with Bakong</button>
        </form>

        <section id="payment" aria-live="polite">
            <div id="qr"></div>
            <p id="reference"></p>
            <p id="status">Scan the QR code with Bakong or a supported banking app.</p>
        </section>

        <section id="receipt" aria-live="polite">
            <h2>Payment successful</h2>
            <div class="receipt-row">
                <span class="receipt-label">Reference</span>
                <span id="receipt-reference" class="receipt-value"></span>
            </div>
            <div class="receipt-row">
                <span class="receipt-label">Amount</span>
                <span id="receipt-amount" class="receipt-value"></span>
            </div>
            <div class="receipt-row">
                <span class="receipt-label">Transaction</span>
                <span id="receipt-transaction" class="receipt-value"></span>
            </div>
            <div class="receipt-row">
                <span class="receipt-label">Paid at</span>
                <span id="receipt-paid-at" class="receipt-value"></span>
            </div>
        </section>
    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const form = document.getElementById('checkout-form');
        const button = document.getElementById('pay-button');
        const payment = document.getElementById('payment');
        const qr = document.getElementById('qr');
        const reference = document.getElementById('reference');
        const statusText = document.getElementById('status');
        const receipt = document.getElementById('receipt');
        const receiptReference = document.getElementById('receipt-reference');
        const receiptAmount = document.getElementById('receipt-amount');
        const receiptTransaction = document.getElementById('receipt-transaction');
        const receiptPaidAt = document.getElementById('receipt-paid-at');
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const receiptStorageKey = 'bakong_last_payment';
        let statusTimer;
        let currentPayment;

        displaySavedReceipt();

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            clearInterval(statusTimer);
            receipt.style.display = 'none';
            setStatus('Creating your payment...');
            button.disabled = true;
            payment.style.display = 'block';

            try {
                const data = await postJson('{{ route('bakong.payment.create') }}', {
                    amount: document.getElementById('amount').value,
                    currency: document.getElementById('currency').value,
                });

                if (typeof QRCode === 'undefined') {
                    throw new Error('The QR library could not be loaded.');
                }

                qr.replaceChildren();
                new QRCode(qr, { text: data.qr, width: 240, height: 240 });
                reference.textContent = `${data.reference} - ${data.amount} ${data.currency}`;
                setStatus('Scan the QR code with Bakong or a supported banking app.');
                currentPayment = {
                    reference: data.reference,
                    amount: data.amount,
                    currency: data.currency,
                    md5: data.md5,
                };

                statusTimer = setInterval(() => checkPayment(data.md5), 3000);
                setTimeout(() => clearInterval(statusTimer), 5 * 60 * 1000);
            } catch (error) {
                setStatus(error.message, 'error');
            } finally {
                button.disabled = false;
            }
        });

        async function checkPayment(md5) {
            try {
                const data = await postJson('{{ route('bakong.payment.status') }}', { md5 });

                if (data.paid) {
                    clearInterval(statusTimer);
                    setStatus('Payment received. Thank you!', 'success');
                    saveReceipt(currentPayment, data.transaction);
                }
            } catch (error) {
                setStatus(error.message, 'error');
            }
        }

        async function postJson(url, body) {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(body),
            });
            const data = await response.json();

            if (!response.ok) {
                const validationMessage = data.errors
                    ? Object.values(data.errors).flat()[0]
                    : null;
                throw new Error(validationMessage || data.message || 'Something went wrong.');
            }

            return data;
        }

        function setStatus(message, type = '') {
            statusText.textContent = message;
            statusText.className = type;
        }

        function saveReceipt(paymentData, transactionData = null) {
            if (!paymentData) {
                return;
            }

            const savedPayment = {
                ...paymentData,
                amount: transactionData?.amount ?? paymentData.amount,
                currency: transactionData?.currency ?? paymentData.currency,
                transactionId: transactionData?.id ?? null,
                paidAt: normalizePaidAt(transactionData?.paid_at),
            };

            localStorage.setItem(receiptStorageKey, JSON.stringify(savedPayment));
            displayReceipt(savedPayment);
        }

        function displaySavedReceipt() {
            try {
                const savedPayment = JSON.parse(localStorage.getItem(receiptStorageKey));

                if (savedPayment) {
                    displayReceipt(savedPayment);
                }
            } catch (error) {
                localStorage.removeItem(receiptStorageKey);
            }
        }

        function displayReceipt(paymentData) {
            receiptReference.textContent = paymentData.reference;
            receiptAmount.textContent = `${paymentData.amount} ${paymentData.currency}`;
            receiptTransaction.textContent = paymentData.transactionId || 'Confirmed by Bakong';
            receiptPaidAt.textContent = new Date(paymentData.paidAt).toLocaleString();
            receipt.style.display = 'block';
        }

        function normalizePaidAt(value) {
            if (!value) {
                return new Date().toISOString();
            }

            const numericValue = Number(value);
            const date = Number.isFinite(numericValue)
                ? new Date(numericValue)
                : new Date(value);

            return Number.isNaN(date.getTime())
                ? new Date().toISOString()
                : date.toISOString();
        }
    </script>
</body>
</html>
