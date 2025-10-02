<?php
$conn = new mysqli("localhost","root","","food_order_db");
if ($conn->connect_error) die("Lỗi kết nối: ".$conn->connect_error);
session_start();
if(!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

// ===== THÊM DỮ LIỆU MẪU VÀO BẢNG FOODS (chạy 1 lần) =====
$count = $conn->query("SELECT COUNT(*) as c FROM foods")->fetch_assoc()['c'];
if($count == 0){
    $sampleFoods = [
        ["Pizza Hải sản", 150000, "pizza.jpg"],
        ["Bún Bò Huế", 45000, "bunbohue.jpg"],
        ["Trà Sữa Trân Châu", 30000, "trasua.jpg"],
        ["Cơm Gà Xối Mỡ", 55000, "comga.jpg"],
        ["Phở Bò Hà Nội", 60000, "phobo.jpg"],
        ["Gà Rán Giòn Cay", 70000, "garan.jpg"],
        ["Bánh Mì Thịt Nướng", 25000, "banhmi.jpg"],
        ["Sushi Cá Hồi", 150000, "sushi.jpg"]
    ];
    foreach($sampleFoods as $f){
        $conn->query("INSERT INTO foods (name, price, image) VALUES ('{$f[0]}','{$f[1]}','{$f[2]}')");
    }
}

// ===== Thêm vào giỏ hàng =====
if(isset($_POST['add_to_cart'])){
    $id = (int)$_POST['id'];
    if(!isset($_SESSION['cart'][$id])){
        $food = $conn->query("SELECT * FROM foods WHERE id=$id")->fetch_assoc();
        if($food) $_SESSION['cart'][$id] = ["data"=>$food,"qty"=>1];
    } else {
        $_SESSION['cart'][$id]['qty']++;
    }
}

// ===== Thanh toán =====
// ===== Thanh toán =====
$success = false;
$order_code = "";
if(isset($_POST['checkout'])){
    $name = $conn->real_escape_string($_POST['name']);
    $phone = $conn->real_escape_string($_POST['phone']);
    $address = $conn->real_escape_string($_POST['address']);
    $method = $conn->real_escape_string($_POST['method']);
    $payment_info = $conn->real_escape_string($_POST['payment_info']);
    $total = 0;
    foreach($_SESSION['cart'] as $c) {
        $total += $c['data']['price'] * $c['qty'];
    }
    if($total>0){
        // Tạo mã đơn hàng theo định dạng YYYYMMDDxxxx
        $today = date("Ymd");
        $result = $conn->query("SELECT COUNT(*) as c FROM orders WHERE DATE(created_at) = CURDATE()");
        $count_today = $result->fetch_assoc()['c'] + 1; 
        $seq = str_pad($count_today, 4, "0", STR_PAD_LEFT); 
        $order_code = $today . $seq;

        // Lưu đơn hàng (orders)
        $conn->query("INSERT INTO orders (order_code, customer_name, customer_phone, customer_address, payment_method, payment_info, total, created_at)
                      VALUES ('$order_code','$name','$phone','$address','$method','$payment_info','$total',NOW())");

        // Lấy id đơn hàng vừa thêm
        $order_id = $conn->insert_id;

        // Lưu từng sản phẩm vào order_items
        foreach($_SESSION['cart'] as $c){
            $food_id = $c['data']['id'];
            $qty = $c['qty'];
            $price = $c['data']['price'];
            $conn->query("INSERT INTO order_items (order_id, food_id, quantity, price)
                          VALUES ('$order_id','$food_id','$qty','$price')");
        }

        // Xóa giỏ hàng
        $_SESSION['cart'] = [];
        $success = true;
    }
}

?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<title>EatCrew</title>
<style>
body {
  font-family: 'Trebuchet MS', sans-serif;
  background: #1e1e1e url('https://www.transparenttextures.com/patterns/dark-wood.png');
  margin: 0;
  padding: 0;
  color: #f5f5f5;
}

header {
  background: #2c2c2c;
  color: #f0d78c;
  text-align: center;
  padding: 20px;
  font-size: 50px;
  font-weight: bold;
  text-transform: uppercase;
  letter-spacing: 2px;
  box-shadow: 0 4px 8px rgba(0,0,0,.5);
}

.container {
  width: 90%;
  max-width: 1200px;
  margin: 20px auto;
}

.menu {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 20px;
}

.card {
  background: #fff;
  border-radius: 12px;
  padding: 15px;
  text-align: center;
  box-shadow: 0 3px 8px rgba(0,0,0,.15);
  transition: transform .2s ease;
}
.card:hover {
  transform: translateY(-5px);
}

.card img {
  width: 100%;
  height: 160px;
  object-fit: cover;
  border-radius: 10px;
  margin-bottom: 10px;
}

.card h3 {
  font-size: 18px;
  margin: 8px 0;
  color: #333;
}

.card p {
  font-size: 14px;
  color: #555;
  margin: 5px 0;
}

.card b {
  color: #e74c3c;
  font-size: 16px;
}


button,
input[type=submit] {
  background: #8b5e3c;
  color: white;
  border: none;
  padding: 8px 14px;
  border-radius: 6px;
  cursor: pointer;
  margin-top: 10px;
  transition: .2s;
  font-weight: bold;
}
button:hover,
input[type=submit]:hover {
  background: #a9744f;
}

.cart-box {
  background: #2e2e2e;
  padding: 20px;
  border-radius: 10px;
  box-shadow: 0 3px 10px rgba(0,0,0,.7);
  margin-top: 30px;
}
.cart-item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 0;
  border-bottom: 1px solid #444;
}
.total {
  font-size: 18px;
  font-weight: bold;
  text-align: right;
  margin-top: 10px;
  color: #f0d78c;
}

form.checkout input,
form.checkout textarea,
form.checkout select {
  width: 100%;
  padding: 10px;
  margin-bottom: 10px;
  border: 1px solid #666;
  border-radius: 6px;
  background: #1e1e1e;
  color: #f5f5f5;
}

.payment-fields {
  display: none;
}

.qty-btn {
  cursor: pointer;
  color: #f0d78c;
  font-weight: bold;
  padding: 0 8px;
}

.success-popup {
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(0,0,0,.8);
  display: flex;
  justify-content: center;
  align-items: center;
}
.success-box {
  background: #2c2c2c;
  padding: 30px;
  border-radius: 10px;
  text-align: center;
  font-size: 20px;
  color: #f0d78c;
  box-shadow: 0 0 15px rgba(0,0,0,.7);
}
.order-code {
  margin-top: 15px;
  font-size: 22px;
  font-weight: bold;
  color: #ffcc00;
}
footer {
  text-align: center;
  padding: 15px;
  color: #999;
  margin-top: 40px;
  background: #2c2c2c;
  border-top: 1px solid #444;
}
</style>
<script>
function updateCart(action,id){
    fetch('ajax_cart.php?action='+action+'&id='+id)
    .then(r=>r.text())
    .then(html=>{
        document.getElementById('cart-content').innerHTML = html;
    });
}
function showFields(){
    let method=document.querySelector("select[name='method']").value;
    document.querySelectorAll(".payment-fields").forEach(e=>e.style.display="none");
    if(method==='Momo') document.getElementById("momo").style.display="block";
    if(method==='Bank') document.getElementById("bank").style.display="block";
}
</script>
</head>
<body>
<header>EatCrew</header>
<div class="container">

<h2>Menu</h2>
<div class="menu">
<?php
$foods=$conn->query("SELECT * FROM foods");
while($f=$foods->fetch_assoc()): ?>
  <div class="card">
    <img src="image/<?= $f['image'] ?>" 
         alt="<?= $f['name'] ?>" 
         style="width:250px;height:250px;object-fit:cover;border-radius:10px;">
    <h3><?= $f['name'] ?></h3>
    <p><?= $f['description'] ?></p>
    <p><b><?= number_format($f['price'],0,',','.') ?> VND</b></p>
    <form method="post">
      <input type="hidden" name="id" value="<?= $f['id'] ?>">
      <button type="submit" name="add_to_cart">🛒 Thêm vào giỏ</button>
    </form>
  </div>
<?php endwhile; ?>
</div>
<div class="cart-box" id="cart-content">
<?php include "ajax_cart.php"; // lần đầu load ?>
</div>

</div>
<footer>© Ăn cùng crew, chill cùng vibe</footer>

<?php if($success): ?>
<div class="success-popup">
    <div class="success-box">
        🎉 Thanh toán thành công!<br><br>
        <div class="order-code">Mã đơn hàng: <?= $order_code ?></div><br>
        <a href="menu.php"><button>Quay lại Menu</button></a>
    </div>
</div>
<?php endif; ?>
</body>
</html>
