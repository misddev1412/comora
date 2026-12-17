# Kế hoạch hoàn thiện vận hành admin

Admin đã có quản lý danh mục, biến thể, nội dung, thư viện tệp và giao diện. Luồng báo giá mới dừng ở cập nhật trạng thái yêu cầu. Đơn đã nhập chỉ xem được, dù cửa hàng đã cho khách tra cứu tiến độ. Trang Tổng quan chưa có số liệu đơn và lượt truy cập.

- [x] Liên kết đơn với yêu cầu báo giá bằng khóa ngoại duy nhất. Dùng giao dịch PostgreSQL để lưu đơn và các dòng hàng, rồi đóng yêu cầu. Giữ thông tin mặt hàng và biến thể theo báo giá. Điền sẵn giá đã ghi nhận và yêu cầu nhân viên nhập giá còn trống.
- [x] Thêm thao tác tạo đơn ở **Yêu cầu báo giá** và đường dẫn mở đơn đã tạo. Trong **Đơn hàng**, cho phép cập nhật tiến độ, ghi chú nội bộ và ghi nhận tiền đã thu. Giữ số tiền lịch sử chính xác đến hai chữ số thập phân.
- [x] Thêm số đơn chờ xác nhận và số liệu lượt truy cập vào **Tổng quan**. Dùng lại `VisitStatistics` để dashboard và cửa hàng dùng cùng cách đếm.
- [x] Chạy migration và bộ kiểm thử trên PostgreSQL riêng. Kiểm tra việc tạo đơn với giá còn trống, gửi lại thao tác, cập nhật đơn lịch sử và tra cứu trạng thái vừa cập nhật từ cửa hàng.

Toàn bộ 203 kiểm thử đã qua trên PostgreSQL sau khi tích hợp với bản cập nhật admin. Migration liên kết báo giá với đơn hàng chạy thành công, hoàn tác được và chạy lại thành công.
