# Các việc cần hoàn thiện trong Admin

1. **Đồng bộ bộ lọc tồn kho — đã thực hiện.** Dùng chung quy tắc Hết hàng với Tổng quan và tab Sản phẩm. Đưa sản phẩm chưa có biến thể hoặc có tồn chưa xác nhận, đồng thời chưa có biến thể còn hàng, vào nhóm Chưa cập nhật. Kiểm thử tồn bằng 0, tồn chưa biết và sản phẩm có nhiều biến thể với mức tồn khác nhau.
2. **Đối soát thanh toán theo kỳ — đã thực hiện.** Kế toán xem khoản thu và hoàn theo ngày ghi nhận, phương thức và mã tham chiếu. Tổng thu, tổng hoàn và thu ròng tính trên toàn bộ kết quả lọc. Số dư đầu kỳ của đơn được giữ trong lịch sử từng đơn.
3. **Quy tắc chuyển trạng thái đơn — đã thực hiện.** Đơn phải được xác nhận trước khi giao, có thể qua bước Đang xử lý. Có thể hủy trước khi giao và ghi nhận trả hàng khi đơn đang giao hoặc đã giao. Hủy hoặc trả hàng hoàn đúng lượng tồn đã trừ một lần. Cập nhật hàng loạt áp dụng quy tắc cho từng đơn và giữ nguyên cả nhóm nếu có đơn chuyển sai bước. Đơn cũ thiếu dữ liệu trừ tồn giữ nguyên số tồn.
