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
    </main>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
        const form = document.getElementById('checkout-form');
        const button = document.getElementById('pay-button');
        const payment = document.getElementById('payment');
        const qr = document.getElementById('qr');
        const reference = document.getElementById('reference');
        const statusText = document.getElementById('status');
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        let statusTimer;

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            clearInterval(statusTimer);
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
    </script>
</body>
</html>
