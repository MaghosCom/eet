# Maghos_Eet

Magento 2 module that sends sales receipts to the Czech Electronic Registration of Sales (EET 2.0, interface v4, valid from 1. 1. 2027).

- One sale receipt per invoice with the invoice total and invoice number.
- One refund receipt per credit memo with the (negative) credit memo total.
- Amounts are sent in CZK; other order or base currencies are converted with the store currency rates.
- The acknowledgement code (POK) returned by EET is stored and shown with the invoice and credit memo in the admin, in the customer account, on print pages (Luma and Hyvä) and in PDFs.
- Receipts are sent immediately or queued and sent by cron every minute; failed receipts are retried twice more in 10-minute intervals and can be queued again from the admin grids.

## Requirements

- Magento 2.4.x / Mage-OS (tested up to Magento 2.4.9 / Mage-OS 3.x)
- PHP 7.4 – 8.4 with `curl`, `dom` and `openssl` extensions
- Cash register certificate (`.p12`) issued in the MOJE daně (DIS+) portal

## Installation

Copy the module to `app/code/Maghos/Eet` (or install the `maghos/eet` Composer package) and run:

```bash
bin/magento module:enable Maghos_Eet
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

## Configuration

**Stores → Configuration → Sales → EET → Eet Integration** (default, website and store view scope):

| Field | Description |
|-------|-------------|
| Enable Eet Integration | Turns receipt sending on. Default: No. |
| Test Environment | Use the EET playground (`pg.trzbyeet.gov.cz`) instead of production. Default: Yes. |
| EIC | Taxpayer's VAT ID (EIČ), e.g. `CZ12345678`. |
| Registrating Unit ID | Unit identifier assigned in the MOJE daně (DIS+) portal. |
| Checkout ID | Identifier of the checkout device the revenue is registered on. |
| Certificate File | `.p12` certificate. If OpenSSL 3 cannot read it (no legacy provider), convert it to PEM: `openssl pkcs12 -legacy -in cert.p12 -out cert.pem` and upload the PEM with the same password. |
| Certificate password | Password of the certificate. |
| Payment methods | Receipts are sent only for orders paid by these methods. |
| Send Receipt Immediately | Yes: the receipt is sent right after the invoice or credit memo is created. No: it is queued and sent by cron within a minute, so saving the invoice or credit memo does not wait for EET. Default: No. |
| Test EET Config | Sends a verification receipt with the saved settings. In production it uses verification mode, so nothing is registered. Save the settings first. |

A playground certificate works only with the test environment and a production certificate only with production.

## How it works

1. **Invoice saved:** if EET is enabled for the order's store and the payment method is selected, a sale receipt is created once per invoice.
2. **Credit memo saved:** if the order already has an EET record, a refund receipt is created once per credit memo.
3. **Send or queue:** with *Send Receipt Immediately* set to Yes the receipt is sent at once; with No it is queued for the next cron run. A receipt whose immediate send fails is queued too.
4. Each receipt is stored in the `maghos_eet_record` table with one of these statuses:
   - **Sent**: accepted, POK stored.
   - **Failed**: connection problem or temporary EET error.
   - **Rejected**: EET refused the receipt permanently; see the log.
   - **Not sent yet**: queued, not sent yet.

   The same table holds the queue: `scheduled_at` is the UTC time of the next send (empty when not queued) and `attempts` is the number of failed sends.
5. **Cron** `imaghoseet_send_queue` (every minute) sends the queued receipts that are due, even if EET has been disabled since. A failed receipt is retried in 10 minutes, up to three sends in total; after that it stays *Failed* and leaves the queue. Sent and rejected receipts leave the queue at once.
6. **Manual resend:** the *Sales → Invoices* and *Sales → Credit Memos* grids have an **EET** status column and a **Resend EET** mass action. It does not send anything itself: it queues the selected receipts that are not sent (including rejected ones) with the attempt counter reset, so cron sends them within a minute.

Errors and warnings are written to the Magento system/exception log with the `EET:` prefix.

## ACL

- `Maghos_Eet::manage_eet`: access to the EET configuration section.
- `Maghos_Eet::resend`: Resend EET mass action (under Sales → Operations).

## Translations

`en_US` and `cs_CZ` are included.

## Support

Maghos, support@maghos.com. Proprietary module, see http://www.maghos.com/business-license.
