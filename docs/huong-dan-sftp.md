# Gửi ảnh sản phẩm qua SFTP

## Thông tin cần cho một tài khoản

| Mục | Ví dụ | Ghi chú |
|---|---|---|
| Tên SFTP | `lan` | Chữ thường không dấu, số hoặc dấu gạch ngang |
| Email tài khoản quản trị | `lan@example.com` | Tài khoản phải sửa được sản phẩm và tải được ảnh |
| Khóa công khai | file `.pub` | Nhân viên tự tạo. Không gửi file khóa riêng |

## Nhân viên tạo khóa

Mở Terminal (macOS) hoặc PowerShell (Windows), chạy lệnh dưới rồi bấm Enter cho đến hết. Nên đặt mật khẩu cho khóa khi được hỏi.

```bash
ssh-keygen -t ed25519 -f comora-sftp -C comora-sftp
```

Lệnh tạo hai file trong thư mục đang mở:

- `comora-sftp.pub`: khóa công khai, gửi file này cho người quản trị.
- `comora-sftp`: khóa riêng, giữ trên máy và không gửi cho ai.

## Cài FileZilla

Vào **File › Site Manager › New site**:

- Protocol: **SFTP**
- Host: địa chỉ máy chủ do người quản trị cung cấp
- Port: **2222**
- Logon Type: **Key file**
- User: tên SFTP
- Key file: chọn file `comora-sftp` (không có đuôi `.pub`)

Lần đầu kết nối, FileZilla hiện mã nhận dạng máy chủ. Đối chiếu với mã do người quản trị gửi rồi mới bấm OK.

## Gửi ảnh

1. Đặt tên ảnh theo SKU sản phẩm: `LOC-01.jpg` là ảnh đại diện, `LOC-01_2.jpg`, `LOC-01_3.jpg` là ảnh phụ.
2. Thả ảnh vào thư mục `cho-xu-ly`. Ảnh JPG, PNG, WebP, GIF hoặc AVIF, tối đa 5 MB.
3. Đợi 1–2 phút rồi làm mới danh sách:
   - `da-xong`: ảnh đã gắn vào sản phẩm.
   - `loi`: ảnh chưa gắn được. Mở file `.txt` cùng tên để xem lý do, sửa rồi thả lại vào `cho-xu-ly`.

Ảnh cũ của sản phẩm không bị thay. File trong `da-xong` và `loi` tự xóa sau 30 ngày.
