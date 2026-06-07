# Laravel Bakong KHQR Checkout

A small Laravel 12 example showing how to:

- Generate an individual Bakong KHQR payment.
- Display the KHQR code on a checkout page.
- Check the transaction status by MD5.
- Support both USD and KHR payments.
- Save and restore the last confirmed receipt with browser `localStorage`.

This project uses `IndividualInfo` and `BakongKHQR::generateIndividual()` from the
[`fidele007/bakong-khqr-php`](https://packagist.org/packages/fidele007/bakong-khqr-php) package.

## Requirements

- PHP 8.2 or newer
- Composer
- A Bakong account ID
- A Bakong API token for checking transactions

Register for a Bakong API token at:

<https://api-bakong.nbc.gov.kh/register>

Official Bakong API documentation:

<https://api-bakong.nbc.gov.kh/document>

## Installation

```bash
git clone YOUR_REPOSITORY_URL
cd bakong
composer install
cp .env.example .env
php artisan key:generate
```

The KHQR SDK is already listed in `composer.json`. For a new Laravel project,
install it with:

```bash
composer require fidele007/bakong-khqr-php:^1.2
```

## Bakong Configuration

Add your merchant information to `.env`:

```env
BAKONG_ACCOUNT_ID=your_account@your_bank
BAKONG_MERCHANT_NAME="My Store"
BAKONG_MERCHANT_CITY="PHNOM PENH"
BAKONG_API_TOKEN=your_bakong_api_token
BAKONG_TEST_MODE=false
BAKONG_QR_LIFETIME_MINUTES=5
```

Then clear cached configuration:

```bash
php artisan config:clear
```

### Environment Variables

| Variable | Required | Description |
| --- | --- | --- |
| `BAKONG_ACCOUNT_ID` | Yes | Bakong account that receives the payment. |
| `BAKONG_MERCHANT_NAME` | Yes | Name shown in the KHQR payment. |
| `BAKONG_MERCHANT_CITY` | Yes | Merchant city, for example `PHNOM PENH`. |
| `BAKONG_API_TOKEN` | For status checks | Secret token used by the server to call the Bakong API. |
| `BAKONG_TEST_MODE` | No | Use `true` for the Bakong SIT API and `false` for production. |
| `BAKONG_QR_LIFETIME_MINUTES` | No | Dynamic QR lifetime. Keep this at 10 minutes or less. |

Do not commit a real `BAKONG_API_TOKEN` to Git or expose it in JavaScript.

## Run the Project

```bash
php artisan serve
```

Open <http://127.0.0.1:8000> and click **Pay with Bakong**.

The checkout page will:

1. Send the amount and currency to Laravel.
2. Generate an individual KHQR payload on the server.
3. Display the payload as a QR code.
4. Check the transaction status every three seconds.
5. Show a success message when Bakong confirms the payment.
6. Save the confirmed receipt in `localStorage` and display it after refresh.

## API Endpoints

### Create Payment

```http
POST /bakong/payment
Content-Type: application/json
```

Request:

```json
{
  "amount": 1,
  "currency": "USD"
}
```

Supported currencies are `USD` and `KHR`.

Example response:

```json
{
  "qr": "000201010212...",
  "md5": "32_character_md5_value",
  "reference": "INV-20260607120000",
  "amount": 1,
  "currency": "USD",
  "expires_at": "2026-06-07T12:05:00+00:00"
}
```

The `qr` value is the KHQR payload. The browser converts it into a visual QR
code. Keep the returned `md5` value because it is needed to verify payment.

### Check Transaction

```http
POST /bakong/payment/status
Content-Type: application/json
```

Request:

```json
{
  "md5": "32_character_md5_value"
}
```

Pending response:

```json
{
  "paid": false,
  "message": "Waiting for payment.",
  "transaction": null
}
```

Successful response:

```json
{
  "paid": true,
  "message": "Success",
  "transaction": {
    "id": "bakong_transaction_hash",
    "amount": 1,
    "currency": "USD",
    "paid_at": 1780827000000
  }
}
```

## Successful Receipt Storage

After the status endpoint returns `"paid": true`, the checkout page stores the
last confirmed receipt in browser `localStorage` using this key:

```text
bakong_last_payment
```

Example stored value:

```json
{
  "reference": "INV-20260607120000",
  "amount": 1,
  "currency": "USD",
  "md5": "32_character_md5_value",
  "transactionId": "bakong_transaction_hash",
  "paidAt": "2026-06-07T12:01:20.000Z"
}
```

The receipt displays immediately after confirmation. When the customer refreshes
or returns to the page in the same browser, the page reads this value and displays
the reference, amount, transaction ID, and payment date again.

Basic JavaScript flow:

```javascript
const receiptStorageKey = 'bakong_last_payment';

localStorage.setItem(receiptStorageKey, JSON.stringify(confirmedPayment));

const savedPayment = JSON.parse(localStorage.getItem(receiptStorageKey));
```

`localStorage` is only used for customer-facing display. A user can edit or
delete browser storage, so it must never be used as authoritative proof of
payment. Save verified orders and transactions in your server database for a
production application.

## Main SDK Code

Payment creation uses `IndividualInfo`, not `MerchantInfo`:

```php
use KHQR\BakongKHQR;
use KHQR\Helpers\KHQRData;
use KHQR\Models\IndividualInfo;

$payment = new IndividualInfo(
    bakongAccountID: config('services.bakong.account_id'),
    merchantName: config('services.bakong.merchant_name'),
    merchantCity: config('services.bakong.merchant_city'),
    currency: KHQRData::CURRENCY_USD,
    amount: 1.00,
    billNumber: 'INV-1001',
    purposeOfTransaction: 'Checkout payment',
    expirationTimestamp: (string) floor((microtime(true) + 5 * 60) * 1000),
);

$result = BakongKHQR::generateIndividual($payment);

$qrPayload = $result->data['qr'];
$md5 = $result->data['md5'];
```

Transaction verification is performed server-side:

```php
$bakong = new BakongKHQR(config('services.bakong.token'));
$response = $bakong->checkTransactionByMD5($md5);

$paid = ($response['responseCode'] ?? null) === 0
    && ! empty($response['data']);
```

## Project Files

| File | Purpose |
| --- | --- |
| `app/Services/KHQRService.php` | Generates KHQR and checks transaction status. |
| `app/Http/Controllers/BakongPaymentController.php` | Validates HTTP requests and returns JSON. |
| `resources/views/home.blade.php` | Checkout form, QR display, status polling, and local receipt storage. |
| `routes/web.php` | Checkout and Bakong payment routes. |
| `config/services.php` | Maps the Bakong `.env` configuration. |

## Testing

Run all tests:

```bash
php artisan test
```

Run only the Bakong checkout tests:

```bash
php artisan test --filter=BakongPaymentTest
```

The automated tests confirm local KHQR generation and request validation. They
do not send a real payment or call the live Bakong transaction API.

## Production Notes

- Create and store an order in your database before generating a payment.
- Generate a unique reference for every order. For high traffic, do not rely
  only on a timestamp.
- Save the KHQR MD5 against the order on the server.
- Save the confirmed transaction ID and payment response in your database.
- Never trust an amount, order ID, or MD5 supplied only by the browser.
- Never trust `localStorage` as proof that an order was paid.
- When Bakong reports success, verify the paid amount, currency, destination
  account, and reference before marking the order as paid.
- Make payment completion idempotent so the same transaction cannot fulfill an
  order twice.
- Add rate limiting to payment creation and status endpoints.
- Use HTTPS in production.
- The included frontend loads `qrcodejs` from a CDN. Host the library locally if
  your deployment uses a strict Content Security Policy or has no internet access.

This repository is a simple integration example. Add persistent orders,
authentication, authorization, and reconciliation before using it for a real
store.

## License

This example project is available under the MIT License.
