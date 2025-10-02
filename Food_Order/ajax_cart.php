<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
if(!isset($_SESSION['cart'])) $_SESSION['cart']=[];

if(isset($_GET['action']) && isset($_GET['id'])){
    $id = (int)$_GET['id'];
    if($_GET['action']=="plus" && isset($_SESSION['cart'][$id])) $_SESSION['cart'][$id]['qty']++;
    if($_GET['action']=="minus" && isset($_SESSION['cart'][$id])){
        $_SESSION['cart'][$id]['qty']--;
        if($_SESSION['cart'][$id]['qty']<=0) unset($_SESSION['cart'][$id]);
    }
    if($_GET['action']=="cancel") $_SESSION['cart'] = [];
}

if(empty($_SESSION['cart'])){
    echo "<p>🛒 Giỏ hàng trống</p>";
    return;
}

$total=0;
foreach($_SESSION['cart'] as $id=>$c){
    $line = $c['data']['price'] * $c['qty'];
    $total += $line;
    echo "<div class='cart-item'>"
       .$c['data']['name']." - ".number_format($c['data']['price'],0,',','.')." VND
       <div>
       <span class='qty-btn' onclick=\"updateCart('minus',$id)\">➖</span>"
       .$c['qty'].
       "<span class='qty-btn' onclick=\"updateCart('plus',$id)\">➕</span>
       </div></div>";
}
echo "<p class='total'>Tổng: ".number_format($total,0,',','.')." VND</p>";
echo "<a class='qty-btn' onclick=\"updateCart('cancel',0)\">🗑️ Hủy giỏ hàng</a>";

echo '<h3>📦 Thông tin giao hàng</h3>
<form method="post" class="checkout">
<input name="name" placeholder="Tên khách hàng" required>
<input name="phone" placeholder="Số điện thoại" required>
<textarea name="address" placeholder="Địa chỉ giao hàng" required></textarea>
<textarea name="note" placeholder="Ví dụ: Giao sau 7h tối, không bỏ hành..."></textarea>
<select name="method" onchange="showFields()" required>
<option value="">-- Chọn phương thức thanh toán --</option>
<option value="COD">COD (Thanh toán khi nhận hàng)</option>
<option value="Bank">Chuyển khoản ngân hàng</option>
<option value="Momo">Ví Momo</option>
</select>

<div id="bank" class="payment-fields">
<input name="payment_info" placeholder="Nhập mã giao dịch ngân hàng">
</div>
<div id="momo" class="payment-fields">
<input name="payment_info" placeholder="Nhập số điện thoại Momo">
</div>

<input type="submit" name="checkout" value="💳 Thanh Toán">
</form>';
?>
