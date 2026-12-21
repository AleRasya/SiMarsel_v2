# API Accounts (CRUD User)

Semua endpoint di halaman ini **wajib login**. Aturan header, CSRF, dan kode error umum ada di [authentication.md](authentication.md).

| Endpoint | Akses |
|---|---|
| `GET /api/accounts` (melihat daftar akun) | Semua role |
| `POST`, `PUT`/`PATCH`, `DELETE` (membuat, mengubah, menghapus akun) | Admin (`ADM`) untuk semua akun; Manager (`MGR`) hanya untuk akun selain Admin (tidak boleh membuat, mengubah, menghapus, atau menetapkan role Admin) |

| Kondisi | Respons |
|---|---|
| Belum login | `401` `Silakan login terlebih dahulu.` |
| Role selain Admin/Manager memanggil `POST`/`PUT`/`PATCH`/`DELETE`, atau Manager menargetkan/menetapkan role Admin | `403` `Anda tidak memiliki akses untuk melakukan aksi ini.` |
| ID akun tidak ada | `404` `Data tidak ditemukan.` |

## Objek Account

```json
{
    "id": 2,
    "fullname": "Budi Santoso",
    "username": "budi",
    "is_active": true,
    "role": { "code_role": "EMP", "name": "Employee" },
    "division": { "code_division": "IT", "name": "Information Tech" }
}
```

`division` bernilai `null` jika akun tidak punya divisi. `is_active` (boolean) adalah status akun yang tersimpan; akun nonaktif bernilai `false`. Password tidak pernah dikembalikan.

## `GET /api/accounts`

Mengambil seluruh akun, diurutkan berdasarkan `id`.

**200 OK**

```json
{ "data": [ { "id": 1, "...": "..." }, { "id": 2, "...": "..." } ] }
```

## `POST /api/accounts`

Mendaftarkan akun baru. Tidak ada fitur registrasi mandiri, jadi akun hanya bisa dibuat oleh Admin atau Manager (Manager tidak boleh membuat akun dengan role Admin).

**Body**

| Field | Tipe | Aturan |
|---|---|---|
| `fullname` | string | Wajib, maksimal 255 karakter |
| `username` | string | Wajib, unik, 4-25 karakter, hanya huruf, angka, titik, dan underscore |
| `password` | string | Wajib, 8-255 karakter, berisi huruf besar, huruf kecil, angka, dan simbol |
| `role_id` | integer | Wajib, harus ada di tabel `roles` |
| `division_id` | integer / null | Opsional, harus ada di tabel `divisions` |

```json
{
    "fullname": "Budi Santoso",
    "username": "budi",
    "password": "Budi-12345",
    "role_id": 2,
    "division_id": null
}
```

**201 Created**: objek Account di `data`, dengan `"message": "Akun berhasil dibuat."`

**422**, contoh:

```json
{
    "message": "Username sudah digunakan.",
    "errors": { "username": ["Username sudah digunakan."] }
}
```

## `PUT /api/accounts/{id}` atau `PATCH /api/accounts/{id}`

Memperbarui akun berdasarkan ID. **Kirim hanya field yang ingin diubah**, karena field yang tidak dikirim tetap sama. Aturannya sama dengan `POST`, dengan tiga perbedaan:

- `username` boleh tetap sama dengan username akun itu sendiri.
- `password` hanya diubah jika dikirim. Jangan kirim field ini jika password tidak diganti.
- Admin dan Manager tidak bisa mengubah role akunnya sendiri (`422`). Jangan kirim `role_id` saat mengubah akun sendiri; mengirim `role_id` yang sama tetap diterima.

```json
{ "fullname": "Budi S.", "division_id": 1 }
```

**200 OK**: objek Account terbaru di `data`, dengan `"message": "Akun berhasil diperbarui."`

Setiap kali password atau role akun berubah (nilai baru berbeda dari sebelumnya), semua sesi lain milik akun tersebut dihapus sehingga perangkat lain harus login ulang; jika pemilik akun mengganti password-nya sendiri, sesi yang sedang dipakai tetap aktif (bila dipanggil tanpa sesi aktif, seluruh sesi akun dihapus). Setiap kali role berubah, perubahannya dicatat di tabel audit `account_role_changes` (role lama, role baru, siapa yang
mengubah, waktu). Pembuatan akun juga dicatat dengan role lama kosong. Hak akses Tasklist langsung mengikuti role baru
pada request berikutnya, tanpa mengubah histori tugas. Belum ada endpoint untuk membaca audit ini.

Audit tetap tersimpan setelah akun dihapus: `account_id` atau `changed_by` menjadi `null`, sedangkan nama dan username
akun yang diubah serta pengubahnya sudah disalin ke audit saat dicatat. Menghapus akun yang hanya punya audit role
tetap diizinkan. Akun dikunci selama perubahan disimpan, sehingga dua perubahan role yang hampir bersamaan tercatat
berurutan (mis. Staff → Supervisor, lalu Supervisor → Manajer).

**422**, jika Admin atau Manager mencoba mengubah role akunnya sendiri:

```json
{ "message": "Anda tidak dapat mengubah role akun Anda sendiri." }
```

**422**, jika mencoba menurunkan role (atau menonaktifkan di layer service) Admin aktif terakhir:

```json
{ "message": "Admin aktif terakhir tidak dapat dihapus, diturunkan, atau dinonaktifkan." }
```

## `DELETE /api/accounts/{id}`

Menghapus akun berdasarkan ID. Session milik akun tersebut ikut terhapus, sehingga akun itu langsung ter-logout.

**200 OK**

```json
{ "message": "Akun berhasil dihapus." }
```

**422**, jika Admin atau Manager mencoba menghapus akunnya sendiri:

```json
{ "message": "Anda tidak dapat menghapus akun Anda sendiri." }
```

**422**, jika mencoba menghapus Admin aktif terakhir:

```json
{ "message": "Admin aktif terakhir tidak dapat dihapus, diturunkan, atau dinonaktifkan." }
```

**422**, jika akun tercatat di riwayat tugas (pembuat, PIC, pelaku aktivitas, pengirim evidence, reviewer, penulis komentar, atau pembuat agenda). Riwayat tugas harus tetap menunjuk ke akun yang ada, jadi akun seperti ini dinonaktifkan, bukan dihapus:

```json
{ "message": "Akun ini memiliki riwayat tugas dan tidak dapat dihapus. Nonaktifkan akun ini sebagai gantinya." }
```

## Catatan untuk frontend

- Saat ini role dari seeder meliputi Admin (`ADM`), Manager (`MGR`), Staff (`EMP`), Supervisor (`SPV`), dan Freelance (`FRL`).
- Tampilkan `errors.<field>[0]` di bawah field yang sesuai jika mendapat 422.
