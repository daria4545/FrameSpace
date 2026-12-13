<?php
session_start();

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Models.php';

$pdo = Database::getConnection();
$action = isset($_GET['action']) ? $_GET['action'] : '';
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';

$rawInput = file_get_contents('php://input');
$jsonBody = json_decode($rawInput ? $rawInput : '', true);
if (!is_array($jsonBody)) {
    $jsonBody = $_POST;
}

$auth = new AuthService($pdo);
$bookingService = new BookingService($pdo);

try {
    switch ($action) {
        case 'session':
            Response::json(['ok' => true, 'user' => Security::currentUser()]);
            break;

        case 'register':
            if ($method !== 'POST') Response::json(['ok' => false, 'message' => 'Метод не поддерживается'], 405);
            Response::json($auth->register($jsonBody));
            break;

        case 'login':
            if ($method !== 'POST') Response::json(['ok' => false, 'message' => 'Метод не поддерживается'], 405);
            $loginStr = isset($jsonBody['login']) ? (string)$jsonBody['login'] : '';
            $passStr = isset($jsonBody['password']) ? (string)$jsonBody['password'] : '';
            Response::json($auth->login($loginStr, $passStr));
            break;

        case 'logout':
            session_destroy();
            Response::json(['ok' => true]);
            break;

        case 'update_profile':
            $user = Security::requireAuth();
            Response::json($auth->updateProfile((int)$user['id'], $jsonBody));
            break;

        case 'public_data':
            $halls = $pdo->query('SELECT * FROM halls WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
            $services = $pdo->query('SELECT * FROM services WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
            $reviews = $pdo->query(
                'SELECT r.id, r.rating, r.comment, r.created_at, u.full_name AS author_name, h.title AS hall_title
                 FROM reviews r
                 JOIN users u ON r.user_id = u.id
                 JOIN halls h ON r.hall_id = h.id
                 WHERE r.is_approved = 1
                 ORDER BY r.created_at DESC LIMIT 20'
            )->fetchAll();
            Response::json(['ok' => true, 'halls' => $halls, 'services' => $services, 'reviews' => $reviews]);
            break;

        case 'schedule':
            $hallId = (int)(isset($_GET['hall_id']) ? $_GET['hall_id'] : 0);
            $date = trim((string)(isset($_GET['date']) ? $_GET['date'] : date('Y-m-d')));
            $slots = $bookingService->getSchedule($hallId, $date);
            Response::json(['ok' => true, 'date' => $date, 'hall_id' => $hallId, 'busy_slots' => $slots]);
            break;

        case 'calculate_price':
            $hallId = (int)(isset($jsonBody['hall_id']) ? $jsonBody['hall_id'] : 0);
            $date = trim((string)(isset($jsonBody['booking_date']) ? $jsonBody['booking_date'] : date('Y-m-d')));
            $duration = (int)(isset($jsonBody['duration_hours']) ? $jsonBody['duration_hours'] : 1);
            $serviceIds = is_array(isset($jsonBody['service_ids']) ? $jsonBody['service_ids'] : null) ? $jsonBody['service_ids'] : [];
            $promo = isset($jsonBody['promocode']) ? (string)$jsonBody['promocode'] : null;
            Response::json($bookingService->calculatePrice($hallId, $date, $duration, $serviceIds, $promo));
            break;

        case 'create_booking':
            $user = Security::requireAuth();
            Response::json($bookingService->createBooking((int)$user['id'], $jsonBody));
            break;

        case 'my_cabinet':
            $user = Security::requireAuth();
            $uid = (int)$user['id'];

            $bStmt = $pdo->prepare(
                'SELECT b.*, h.title AS hall_title, h.image_url, p.payment_method, p.status AS payment_status
                 FROM bookings b
                 JOIN halls h ON b.hall_id = h.id
                 LEFT JOIN payments p ON p.booking_id = b.id
                 WHERE b.user_id = :uid
                 ORDER BY b.booking_date DESC, b.start_hour DESC'
            );
            $bStmt->execute(['uid' => $uid]);
            $bookings = $bStmt->fetchAll();

            $srvStmt = $pdo->prepare(
                'SELECT bs.booking_id, s.title, bs.price_at_booking
                 FROM booking_services bs
                 JOIN services s ON bs.service_id = s.id
                 JOIN bookings b ON bs.booking_id = b.id
                 WHERE b.user_id = :uid'
            );
            $srvStmt->execute(['uid' => $uid]);
            $srvByBooking = [];
            foreach ($srvStmt->fetchAll() as $row) {
                $srvByBooking[$row['booking_id']][] = $row;
            }
            foreach ($bookings as &$b) {
                $b['services'] = isset($srvByBooking[$b['id']]) ? $srvByBooking[$b['id']] : [];
            }
            unset($b);

            $rStmt = $pdo->prepare(
                'SELECT r.*, h.title AS hall_title FROM reviews r JOIN halls h ON r.hall_id = h.id WHERE r.user_id = :uid ORDER BY r.created_at DESC'
            );
            $rStmt->execute(['uid' => $uid]);
            $reviews = $rStmt->fetchAll();

            $nStmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = :uid ORDER BY created_at DESC LIMIT 30');
            $nStmt->execute(['uid' => $uid]);
            $notifications = $nStmt->fetchAll();

            Response::json([
                'ok' => true,
                'user' => $user,
                'bookings' => $bookings,
                'reviews' => $reviews,
                'notifications' => $notifications,
            ]);
            break;

        case 'cancel_booking':
            $user = Security::requireAuth();
            $bid = (int)(isset($jsonBody['booking_id']) ? $jsonBody['booking_id'] : 0);
            Response::json($bookingService->cancelByUser((int)$user['id'], $bid));
            break;

        case 'reschedule_booking':
            $user = Security::requireAuth();
            $bid = (int)(isset($jsonBody['booking_id']) ? $jsonBody['booking_id'] : 0);
            $ndate = trim((string)(isset($jsonBody['new_date']) ? $jsonBody['new_date'] : ''));
            $nhour = (int)(isset($jsonBody['new_start_hour']) ? $jsonBody['new_start_hour'] : 9);
            Response::json($bookingService->rescheduleByUser((int)$user['id'], $bid, $ndate, $nhour));
            break;

        case 'save_review':
            $user = Security::requireAuth();
            $uid = (int)$user['id'];
            $reviewId = (int)(isset($jsonBody['id']) ? $jsonBody['id'] : 0);
            $hallId = (int)(isset($jsonBody['hall_id']) ? $jsonBody['hall_id'] : 0);
            $rating = max(1, min(5, (int)(isset($jsonBody['rating']) ? $jsonBody['rating'] : 5)));
            $comment = trim((string)(isset($jsonBody['comment']) ? $jsonBody['comment'] : ''));

            if (mb_strlen($comment) < 5) {
                Response::json(['ok' => false, 'message' => 'Текст отзыва слишком короткий']);
            }

            if ($reviewId > 0) {
                $upd = $pdo->prepare('UPDATE reviews SET rating = :rating, comment = :comment, is_approved = 0 WHERE id = :id AND user_id = :uid');
                $upd->execute(['rating' => $rating, 'comment' => $comment, 'id' => $reviewId, 'uid' => $uid]);
                Response::json(['ok' => true, 'message' => 'Отзыв обновлён и отправлен на модерацию']);
            } else {
                $ins = $pdo->prepare('INSERT INTO reviews (user_id, hall_id, rating, comment, is_approved) VALUES (:uid, :hid, :rating, :comment, 0)');
                $ins->execute(['uid' => $uid, 'hid' => $hallId, 'rating' => $rating, 'comment' => $comment]);
                Response::json(['ok' => true, 'message' => 'Спасибо! Отзыв отправлен на модерацию']);
            }
            break;

        case 'delete_review':
            $user = Security::requireAuth();
            $del = $pdo->prepare('DELETE FROM reviews WHERE id = :id AND user_id = :uid');
            $del->execute(['id' => (int)(isset($jsonBody['id']) ? $jsonBody['id'] : 0), 'uid' => (int)$user['id']]);
            Response::json(['ok' => true, 'message' => 'Отзыв удалён']);
            break;

        case 'notifications':
            $user = Security::requireAuth();
            $stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = :uid ORDER BY created_at DESC LIMIT 25');
            $stmt->execute(['uid' => (int)$user['id']]);
            $items = $stmt->fetchAll();
            $unread = 0;
            foreach ($items as $n) {
                if ((int)$n['is_read'] === 0) {
                    $unread++;
                }
            }
            Response::json(['ok' => true, 'notifications' => $items, 'unread_count' => $unread]);
            break;

        case 'read_notifications':
            $user = Security::requireAuth();
            $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid')->execute(['uid' => (int)$user['id']]);
            Response::json(['ok' => true]);
            break;

        case 'admin_dashboard':
            Security::requireAdmin();
            $from = trim((string)(isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01')));
            $to = trim((string)(isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-t')));
            if ($from > $to) {
                $tmp = $from;
                $from = $to;
                $to = $tmp;
            }

            $bStmt = $pdo->prepare(
                'SELECT b.*, u.full_name AS client_name, u.phone AS client_phone, h.title AS hall_title, p.payment_method, p.status AS payment_status
                 FROM bookings b
                 JOIN users u ON b.user_id = u.id
                 JOIN halls h ON b.hall_id = h.id
                 LEFT JOIN payments p ON p.booking_id = b.id
                 ORDER BY b.booking_date DESC, b.start_hour DESC'
            );
            $bStmt->execute();
            $allBookings = $bStmt->fetchAll();

            $kpiStmt = $pdo->prepare(
                'SELECT 
                    COUNT(*) AS total_bookings,
                    COALESCE(SUM(CASE WHEN status != "Отменено" THEN total_price ELSE 0 END), 0) AS revenue,
                    COALESCE(SUM(CASE WHEN status != "Отменено" THEN duration_hours ELSE 0 END), 0) AS booked_hours
                 FROM bookings
                 WHERE booking_date BETWEEN :dfrom AND :dto'
            );
            $kpiStmt->execute(['dfrom' => $from, 'dto' => $to]);
            $kpi = $kpiStmt->fetch();

            $activeHallsCount = (int)$pdo->query('SELECT COUNT(*) FROM halls WHERE is_active = 1')->fetchColumn();
            $daysCount = max(1, (int)((strtotime($to) - strtotime($from)) / 86400) + 1);
            $maxCapacityHours = max(1, $activeHallsCount * $daysCount * 13);
            $occupancyPercent = min(100, round(((float)$kpi['booked_hours'] / $maxCapacityHours) * 100, 1));

            $popStmt = $pdo->prepare(
                'SELECT s.title, COUNT(*) AS cnt
                 FROM booking_services bs
                 JOIN services s ON bs.service_id = s.id
                 JOIN bookings b ON bs.booking_id = b.id
                 WHERE b.booking_date BETWEEN :dfrom AND :dto AND b.status != "Отменено"
                 GROUP BY s.id, s.title
                 ORDER BY cnt DESC LIMIT 1'
            );
            $popStmt->execute(['dfrom' => $from, 'dto' => $to]);
            $popularService = $popStmt->fetch();

            $chartStmt = $pdo->prepare(
                'SELECT DATE_FORMAT(booking_date, "%d.%m") AS label, COALESCE(SUM(total_price), 0) AS total
                 FROM bookings
                 WHERE booking_date BETWEEN :dfrom AND :dto AND status != "Отменено"
                 GROUP BY booking_date
                 ORDER BY booking_date ASC'
            );
            $chartStmt->execute(['dfrom' => $from, 'dto' => $to]);
            $revenueChart = $chartStmt->fetchAll();

            $halls = $pdo->query('SELECT * FROM halls ORDER BY id ASC')->fetchAll();
            $services = $pdo->query('SELECT * FROM services ORDER BY id ASC')->fetchAll();
            $promos = $pdo->query('SELECT * FROM promocodes ORDER BY id DESC')->fetchAll();
            $reviews = $pdo->query(
                'SELECT r.*, u.full_name AS author_name, h.title AS hall_title
                 FROM reviews r
                 JOIN users u ON r.user_id = u.id
                 JOIN halls h ON r.hall_id = h.id
                 ORDER BY r.created_at DESC'
            )->fetchAll();

            Response::json([
                'ok' => true,
                'period' => ['from' => $from, 'to' => $to],
                'kpi' => [
                    'total_bookings' => (int)$kpi['total_bookings'],
                    'revenue' => (float)$kpi['revenue'],
                    'occupancy_percent' => $occupancyPercent,
                    'popular_service' => $popularService ? ($popularService['title'] . ' (' . $popularService['cnt'] . ')') : 'Нет данных',
                ],
                'revenue_chart' => $revenueChart,
                'bookings' => $allBookings,
                'halls' => $halls,
                'services' => $services,
                'promocodes' => $promos,
                'reviews' => $reviews,
            ]);
            break;

        case 'admin_update_booking':
            Security::requireAdmin();
            $bookingId = (int)(isset($jsonBody['booking_id']) ? $jsonBody['booking_id'] : 0);
            $newStatus = (string)(isset($jsonBody['status']) ? $jsonBody['status'] : '');
            $payStatus = (string)(isset($jsonBody['payment_status']) ? $jsonBody['payment_status'] : '');

            $bStmt = $pdo->prepare('SELECT b.*, h.title AS hall_title FROM bookings b JOIN halls h ON b.hall_id = h.id WHERE b.id = :id');
            $bStmt->execute(['id' => $bookingId]);
            $booking = $bStmt->fetch();
            if (!$booking) {
                Response::json(['ok' => false, 'message' => 'Заявка не найдена']);
            }

            if (in_array($newStatus, ['Новая', 'Съемка назначена', 'Завершено', 'Отменено'], true)) {
                $pdo->prepare('UPDATE bookings SET status = :st WHERE id = :id')->execute(['st' => $newStatus, 'id' => $bookingId]);

                $notifTitle = 'Статус бронирования #' . $bookingId . ' изменён';
                $notifMsg = "Ваша заявка в {$booking['hall_title']} на {$booking['booking_date']} ({$booking['start_hour']}:00) получила статус «{$newStatus}».";
                $pdo->prepare('INSERT INTO notifications (user_id, title, message) VALUES (:uid, :title, :msg)')
                    ->execute(['uid' => $booking['user_id'], 'title' => $notifTitle, 'msg' => $notifMsg]);
            }

            if (in_array($payStatus, ['Ожидает оплаты', 'Оплачено', 'Возврат'], true)) {
                $paidAt = ($payStatus === 'Оплачено') ? date('Y-m-d H:i:s') : null;
                $pdo->prepare('UPDATE payments SET status = :pst, paid_at = :pat WHERE booking_id = :bid')
                    ->execute(['pst' => $payStatus, 'pat' => $paidAt, 'bid' => $bookingId]);
            }

            Response::json(['ok' => true, 'message' => 'Заявка обновлена']);
            break;

        case 'admin_save_hall':
            Security::requireAdmin();
            $id = (int)(isset($_POST['id']) ? $_POST['id'] : (isset($jsonBody['id']) ? $jsonBody['id'] : 0));
            $title = trim((string)(isset($_POST['title']) ? $_POST['title'] : (isset($jsonBody['title']) ? $jsonBody['title'] : '')));
            $description = trim((string)(isset($_POST['description']) ? $_POST['description'] : (isset($jsonBody['description']) ? $jsonBody['description'] : '')));
            $price = (float)(isset($_POST['price_per_hour']) ? $_POST['price_per_hour'] : (isset($jsonBody['price_per_hour']) ? $jsonBody['price_per_hour'] : 2500));
            $weekendMult = (float)(isset($_POST['weekend_multiplier']) ? $_POST['weekend_multiplier'] : (isset($jsonBody['weekend_multiplier']) ? $jsonBody['weekend_multiplier'] : 1.15));
            $area = (int)(isset($_POST['area_sqm']) ? $_POST['area_sqm'] : (isset($jsonBody['area_sqm']) ? $jsonBody['area_sqm'] : 50));
            $height = (float)(isset($_POST['ceiling_height']) ? $_POST['ceiling_height'] : (isset($jsonBody['ceiling_height']) ? $jsonBody['ceiling_height'] : 3.5));
            $equip = trim((string)(isset($_POST['base_equipment']) ? $_POST['base_equipment'] : (isset($jsonBody['base_equipment']) ? $jsonBody['base_equipment'] : '')));
            $rules = trim((string)(isset($_POST['studio_rules']) ? $_POST['studio_rules'] : (isset($jsonBody['studio_rules']) ? $jsonBody['studio_rules'] : '')));
            $imageUrl = trim((string)(isset($_POST['image_url']) ? $_POST['image_url'] : (isset($jsonBody['image_url']) ? $jsonBody['image_url'] : 'images/hall-white.jpg')));

            if (!empty($_FILES['image_file']['name']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    if (!is_dir(__DIR__ . '/images')) {
                        mkdir(__DIR__ . '/images', 0775, true);
                    }
                    $fileName = 'hall-' . time() . '-' . mt_rand(100, 999) . '.' . $ext;
                    if (move_uploaded_file($_FILES['image_file']['tmp_name'], __DIR__ . '/images/' . $fileName)) {
                        $imageUrl = 'images/' . $fileName;
                    }
                }
            }

            if ($id > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE halls SET title=:title, description=:desc, price_per_hour=:price, weekend_multiplier=:wmult,
                     area_sqm=:area, ceiling_height=:height, base_equipment=:equip, studio_rules=:rules, image_url=:img WHERE id=:id'
                );
                $stmt->execute([
                    'title' => $title, 'desc' => $description, 'price' => $price, 'wmult' => $weekendMult,
                    'area' => $area, 'height' => $height, 'equip' => $equip, 'rules' => $rules, 'img' => $imageUrl, 'id' => $id
                ]);
            } else {
                $slug = 'hall-' . time();
                $stmt = $pdo->prepare(
                    'INSERT INTO halls (slug, title, description, price_per_hour, weekend_multiplier, area_sqm, ceiling_height, base_equipment, studio_rules, image_url)
                     VALUES (:slug, :title, :desc, :price, :wmult, :area, :height, :equip, :rules, :img)'
                );
                $stmt->execute([
                    'slug' => $slug, 'title' => $title, 'desc' => $description, 'price' => $price, 'wmult' => $weekendMult,
                    'area' => $area, 'height' => $height, 'equip' => $equip, 'rules' => $rules, 'img' => $imageUrl
                ]);
            }
            Response::json(['ok' => true, 'message' => 'Данные зала сохранены']);
            break;

        case 'admin_save_service':
            Security::requireAdmin();
            $id = (int)(isset($jsonBody['id']) ? $jsonBody['id'] : 0);
            $title = trim((string)(isset($jsonBody['title']) ? $jsonBody['title'] : ''));
            $desc = trim((string)(isset($jsonBody['description']) ? $jsonBody['description'] : ''));
            $price = (float)(isset($jsonBody['price']) ? $jsonBody['price'] : 0);
            $isHourly = !empty($jsonBody['is_hourly']) ? 1 : 0;

            if ($id > 0) {
                $pdo->prepare('UPDATE services SET title=:t, description=:d, price=:p, is_hourly=:h WHERE id=:id')
                    ->execute(['t' => $title, 'd' => $desc, 'p' => $price, 'h' => $isHourly, 'id' => $id]);
            } else {
                $pdo->prepare('INSERT INTO services (title, description, price, is_hourly) VALUES (:t, :d, :p, :h)')
                    ->execute(['t' => $title, 'd' => $desc, 'p' => $price, 'h' => $isHourly]);
            }
            Response::json(['ok' => true, 'message' => 'Услуга сохранена']);
            break;

        case 'admin_delete_service':
            Security::requireAdmin();
            $pdo->prepare('UPDATE services SET is_active = 0 WHERE id = :id')->execute(['id' => (int)(isset($jsonBody['id']) ? $jsonBody['id'] : 0)]);
            Response::json(['ok' => true, 'message' => 'Услуга скрыта']);
            break;

        case 'admin_save_promo':
            Security::requireAdmin();
            $code = strtoupper(trim((string)(isset($jsonBody['code']) ? $jsonBody['code'] : '')));
            $type = (isset($jsonBody['discount_type']) && $jsonBody['discount_type'] === 'fixed') ? 'fixed' : 'percent';
            $val = (float)(isset($jsonBody['discount_value']) ? $jsonBody['discount_value'] : 10);
            $validUntil = trim((string)(isset($jsonBody['valid_until']) ? $jsonBody['valid_until'] : date('Y-m-d', strtotime('+30 days'))));
            $limit = max(1, (int)(isset($jsonBody['usage_limit']) ? $jsonBody['usage_limit'] : 50));

            if ($code === '') {
                Response::json(['ok' => false, 'message' => 'Укажите код промокода']);
            }
            $pdo->prepare('INSERT INTO promocodes (code, discount_type, discount_value, valid_until, usage_limit) VALUES (:c, :t, :v, :u, :l)')
                ->execute(['c' => $code, 't' => $type, 'v' => $val, 'u' => $validUntil, 'l' => $limit]);
            Response::json(['ok' => true, 'message' => 'Промокод создан']);
            break;

        case 'admin_toggle_promo':
            Security::requireAdmin();
            $pdo->prepare('UPDATE promocodes SET is_active = 1 - is_active WHERE id = :id')->execute(['id' => (int)(isset($jsonBody['id']) ? $jsonBody['id'] : 0)]);
            Response::json(['ok' => true]);
            break;

        case 'admin_moderate_review':
            Security::requireAdmin();
            $id = (int)(isset($jsonBody['id']) ? $jsonBody['id'] : 0);
            $approve = !empty($jsonBody['is_approved']) ? 1 : 0;
            $pdo->prepare('UPDATE reviews SET is_approved = :app WHERE id = :id')->execute(['app' => $approve, 'id' => $id]);
            Response::json(['ok' => true, 'message' => $approve ? 'Отзыв опубликован на главной' : 'Отзыв скрыт']);
            break;

        default:
            Response::json(['ok' => false, 'message' => 'Неизвестный метод API'], 404);
    }
} catch (Exception $e) {
    Response::json(['ok' => false, 'message' => 'Ошибка сервера: ' . $e->getMessage()], 500);
}
