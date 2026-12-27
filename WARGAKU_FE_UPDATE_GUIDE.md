# WargaKu Frontend Integration Guide (Phase 2)

Panduan integrasi API backend untuk repository Frontend (`WargaKu-FE`). Backend telah diimplementasikan penuh dan diuji dengan 13 feature tests.

## 1. Family Invitation Endpoints (Anggota Keluarga Belum Bergabung)
Middleware `EnsureFamilyMember` akan mengembalikan HTTP `403 Forbidden` dengan kode `FAMILY_NOT_JOINED` jika akun dengan peran `ANGGOTA_KELUARGA` belum tergabung ke rumah (`rumah_id` null atau status belum aktif). Frontend harus menangkap error ini dan mengarahkan pengguna ke halaman **Daftar Undangan Keluarga**.

- **List Undangan:**
  - `GET /api/family/invitations`
  - *Response:* `[ { id, houseNo, inviterName, date } ]`
- **Terima Undangan:**
  - `POST /api/family/invitations/{id}/accept`
  - *Response:* `{ message }`
- **Tolak Undangan:**
  - `POST /api/family/invitations/{id}/reject`
  - *Response:* `{ message }`

---

## 2. Mass Billing / Tagihan Massal Bendahara & Pengurus
- **Terbitkan Tagihan Massal:**
  - `POST /api/bills/bulk`
  - *Payload:*
    ```json
    {
      "title": "Iuran Kebersihan Januari 2027",
      "category": "KEBERSIHAN",
      "description": "Opsional detail",
      "purpose": "Operasional kebersihan lingkungan RT",
      "amount": 50000,
      "period": "2027-01",
      "issuedDate": "2027-01-01",
      "dueDate": "2027-01-20",
      "target": "all", // atau "selected"
      "houseIds": [1, 2, 3] // wajib jika target === "selected"
    }
    ```
- **Daftar Batch Tagihan:**
  - `GET /api/bill-batches`
- **Detail Batch & Status Rumah:**
  - `GET /api/bill-batches/{id}`

---

## 3. Detail Tagihan & Pembayaran
- **Detail Tagihan:**
  - `GET /api/bills/{id}`
  - *Response:* Menyertakan `bill`, `payments`, `totals`, `canPay`, `payAmount`, `paymentMethods`, dan objek `invoice` (`{ available: true/false, paymentId }`).
- **Detail Transaksi Pembayaran:**
  - `GET /api/payments/{id}`
  - *Response:* Menyertakan detail transaksi, bukti, dan flag `invoiceAvailable`.
- **Pratinjau / Download Invoice:**
  - `GET /api/payments/{id}/invoice` (HTML view / Preview)
  - `GET /api/payments/{id}/invoice/pdf` (Download PDF)
