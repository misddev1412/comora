# Kế hoạch hoàn thiện admin sau phân quyền

1. **Nhật ký tài khoản.** Ghi việc tạo, xóa, cấp, đổi và thu hồi quyền, kể cả khi tạo quản trị viên qua Artisan. Lưu vai trò trước và sau, người thao tác và thời điểm trong cùng giao dịch với thay đổi tài khoản. Quản trị viên có thể tìm theo tài khoản hoặc người thao tác và lọc theo loại sự kiện. Kiểm thử quyền truy cập, vai trò bị thu hồi, thao tác bị từ chối và lịch sử sau khi xóa tài khoản.
2. **Đối soát thanh toán.** Ghi từng khoản thu và hoàn tiền cùng phương thức, mã tham chiếu và người thao tác. Đối chiếu số dư đầu kỳ cộng khoản thu trừ khoản hoàn với số tiền thu ròng trên đơn.
3. **Điều chỉnh tồn kho.** Ghi số lượng trước và sau, lý do và người thao tác khi điều chỉnh ngoài đơn hàng. Bổ sung màn hình xem lịch sử theo sản phẩm hoặc biến thể.

Nhật ký tài khoản ghi nhận từ khi triển khai. Tài khoản hiện có xuất hiện trong nhật ký khi có thao tác mới.
