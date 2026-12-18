# Các việc cần hoàn thiện trong Admin

1. **Đồng bộ bộ lọc tồn kho — đã thực hiện.** Dùng chung quy tắc Hết hàng với Tổng quan và tab Sản phẩm. Đưa sản phẩm chưa có biến thể hoặc có tồn chưa xác nhận, đồng thời chưa có biến thể còn hàng, vào nhóm Chưa cập nhật. Kiểm thử tồn bằng 0, tồn chưa biết và sản phẩm có nhiều biến thể với mức tồn khác nhau.
2. **Đối soát thanh toán theo kỳ — đã thực hiện.** Kế toán xem khoản thu và hoàn theo ngày ghi nhận, phương thức và mã tham chiếu. Tổng thu, tổng hoàn và thu ròng tính trên toàn bộ kết quả lọc. Số dư đầu kỳ của đơn được giữ trong lịch sử từng đơn.
3. **Quy tắc chuyển trạng thái đơn.** Rà các bước xác nhận, giao, hủy và trả hàng. Quy định rõ khi nào được chuyển trạng thái và khi nào cần hoàn tồn. Kiểm thử thao tác từng đơn, thao tác hàng loạt và đơn cũ.
