# Kế hoạch hoàn thiện admin

1. **Tính nhất quán của thanh toán.** Dùng chung quy tắc kiểm tra số tiền và trạng thái khi tạo đơn, sửa đơn và ghi nhận thanh toán. Giữ dữ liệu lịch sử khi sửa thông tin ngoài thanh toán. Kiểm thử cả số thập phân, hạ tổng đơn sau khi đã thu tiền và giao dịch xác nhận đơn bị từ chối.
2. **Giao vận.** Bổ sung đơn vị vận chuyển và mã vận đơn trong admin. Hiển thị thông tin giao vận trên trang tra cứu sau khi khách xác thực mã đơn và số điện thoại.
3. **Phân quyền theo công việc.** Xác định quyền cho nhóm bán hàng, kho, kế toán và quản trị viên. Sau khi chốt vai trò, áp dụng chính sách cho từng resource và thao tác hàng loạt.
