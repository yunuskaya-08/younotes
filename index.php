<?php
// === SIMPLE PASSWORD PROTECTION ===
session_start();
$PASSWORD = 'S8u7!fG#k4XqR9zW'; // Change this after upload!

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    if (isset($_POST['login_password']) && $_POST['login_password'] === $PASSWORD) {
        $_SESSION['logged_in'] = true;
    } else {
        echo '<!DOCTYPE html><html><head><title>Login</title></head><body style="font-family:Arial;text-align:center;margin-top:100px;">';
        echo '<form method="POST" style="display:inline-block;border:1px solid #ccc;padding:20px;border-radius:8px;">';
        echo '<h3>Enter Password</h3>';
        echo '<input type="password" name="login_password" autofocus style="padding:5px;"><br><br>';
        echo '<button type="submit" style="padding:5px 10px;">Login</button>';
        echo '</form></body></html>';
        exit;
    }
}

// === Quote of the Day ===
$quote_of_the_day = "“The price of liberty is eternal vigilance.” — Thomas Jefferson";

// === MAIN APP ===
$db = new PDO('sqlite:planner.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$db->exec("CREATE TABLE IF NOT EXISTS calendar_entries (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    date TEXT,
    text TEXT
)");
$db->exec("CREATE TABLE IF NOT EXISTS reminders (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    text TEXT
)");

// Add calendar entry
if (isset($_POST['calendar_date'], $_POST['calendar_entry_text'])) {
    $date = $_POST['calendar_date'];
    $text = trim($_POST['calendar_entry_text']);
    if ($text !== '') {
        $stmt = $db->prepare("INSERT INTO calendar_entries (date, text) VALUES (?, ?)");
        $stmt->execute([$date, $text]);
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?month=" . urlencode($_POST['current_month']));
    exit;
}

// Delete calendar entry
if (isset($_GET['delete_entry'])) {
    $stmt = $db->prepare("DELETE FROM calendar_entries WHERE id = ?");
    $stmt->execute([$_GET['delete_entry']]);
    header("Location: " . $_SERVER['PHP_SELF'] . "?month=" . ($_GET['month'] ?? '2025-11'));
    exit;
}

// Reminders
if (isset($_POST['reminder'])) {
    $stmt = $db->prepare("INSERT INTO reminders (text) VALUES (?)");
    $stmt->execute([$_POST['reminder']]);
    header("Location: " . $_SERVER['PHP_SELF'] . "?month=" . urlencode($_POST['current_month']));
    exit;
}
if (isset($_GET['delete_reminder'])) {
    $stmt = $db->prepare("DELETE FROM reminders WHERE id = ?");
    $stmt->execute([$_GET['delete_reminder']]);
    header("Location: " . $_SERVER['PHP_SELF'] . "?month=" . ($_GET['month'] ?? '2025-11'));
    exit;
}

// General notes
if (isset($_POST['general_notes'])) {
    file_put_contents('general_notes.txt', $_POST['general_notes']);
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Load data
$general_notes = file_exists('general_notes.txt') ? file_get_contents('general_notes.txt') : '';
$calendar_entries = [];
$stmt = $db->query("SELECT * FROM calendar_entries ORDER BY id ASC");
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $calendar_entries[$row['date']][] = $row;
}
$reminders = $db->query("SELECT * FROM reminders ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

// Month logic
$monthsAllowed = ['2025-11','2025-12','2026-01','2026-02','2026-03','2026-04','2026-05'];
$currentMonth = $_GET['month'] ?? '2025-11';
if (!in_array($currentMonth, $monthsAllowed)) $currentMonth = '2025-11';
list($year, $month) = explode('-', $currentMonth);
$daysInMonth = date('t', strtotime("$year-$month-01"));
$firstWeekday = date('N', strtotime("$year-$month-01"));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>YKN</title>
<style>
body { font-family: Arial, sans-serif; margin:0; padding:0; height:100vh; display:flex; }
.container { display:flex; flex:1; height:100vh; }
#calendar-container { flex:2; padding:10px; overflow:hidden; border-right:1px solid #ccc; box-sizing:border-box; }
#sidebar { flex:1; padding:10px; overflow:hidden; box-sizing:border-box; display:flex; flex-direction:column; }

#calendar { 
  display:grid; 
  grid-template-columns: repeat(7, 1fr); 
  gap:4px; 
  height:calc(100% - 80px); 
  padding:6px; 
  box-sizing:border-box;
}
.day { 
  border:1px solid #ccc; 
  padding:4px; 
  cursor:pointer; 
  font-size:12px; 
  border-radius:4px; 
  display:flex; 
  flex-direction:column; 
  background:#fff;
  height:90px;           
  overflow:hidden;       
}
.day.empty { border:none; background:transparent; cursor:default; }
.daynum { font-weight:bold; font-size:13px; margin-bottom:2px; flex:none; }

.entries {
  flex:1;
  overflow-y:auto;       
  display:flex;
  flex-direction:column;
  gap:2px;
  padding-right:2px;     
}
.entry {
  display:flex;
  align-items:flex-start;
  justify-content:space-between;
  gap:4px;
  background:#f7f7f7;
  border-radius:2px;
  padding:1px 2px;
}
.entry .text { flex:1; font-size:11px; white-space:pre-wrap; word-wrap:break-word; }
.entry .del { background:transparent; border:none; color:#900; font-weight:bold; cursor:pointer; padding:0 3px; font-size:12px; line-height:1; }

.month-btn { margin:2px 3px 6px 0; font-size:12px; }
textarea { width:100%; resize:none; margin-bottom:6px; font-size:13px; }
ul { list-style:none; padding:0; margin:0; overflow-y:auto; flex:1; font-size:12px; }
ul li { margin-bottom:4px; }
form { margin-bottom:6px; }
.controls { margin-bottom:8px; }
.header { margin:0 0 4px 0; font-size:16px; }

/* Stretch notes box to fill screen height */
#notes-section { flex:1; display:flex; flex-direction:column; height:100%; }
#notes-form { flex:1; display:flex; flex-direction:column; }
#notes-form textarea { flex:1; min-height:0; }
#notes-form button { flex:none; }

/* Reminders */
.reminder {
  display:flex; 
  justify-content:space-between; 
  align-items:center; 
  gap:4px;
  background:#f7f7f7;
  padding:3px 4px;
  border-radius:2px;
}
.reminder .text { flex:1; word-wrap:break-word; }
.reminder .del { background:transparent; border:none; color:#900; font-weight:bold; cursor:pointer; padding:0 3px; font-size:12px; line-height:1; }

/* Quote styling */
#quote { font-size:12px; font-style:italic; color:#555; margin:0 0 4px 0; }

/* Responsive */
@media (max-width: 800px) {
  body, .container {
    flex-direction: column;
    height: auto;
  }
  #calendar-container {
    flex: none;
    height: auto;
    border-right: none;
    border-bottom: 1px solid #ccc;
  }
  #sidebar {
    flex: none;
    height: auto;
    display: flex;
    flex-direction: row;
    gap: 10px;
  }
  #notes-section, #reminders-section {
    flex: 1;
    min-width: 250px;
    display:flex;
    flex-direction:column;
  }
}
</style>
</head>
<body>

<div class="container">
  <!-- Calendar -->
  <div id="calendar-container">
    <p id="quote"><?=htmlspecialchars($quote_of_the_day)?></p>
    <h3 class="header">Calendar</h3>
    <hr>
    <div class="controls">
      <?php foreach ($monthsAllowed as $m): ?>
        <a href="?month=<?=urlencode($m)?>"><button class="month-btn" <?=($currentMonth==$m?'style="font-weight:bold;"':'')?>><?=date('M Y', strtotime($m.'-01'))?></button></a>
      <?php endforeach; ?>
    </div>

    <div id="calendar">
      <?php for ($b = 1; $b < $firstWeekday; $b++): ?>
        <div class="day empty"></div>
      <?php endfor; ?>

      <?php for ($i = 1; $i <= $daysInMonth; $i++): 
          $dateStr = "$year-$month-" . str_pad($i,2,'0',STR_PAD_LEFT);
          $entries = $calendar_entries[$dateStr] ?? [];
      ?>
        <div class="day" onclick="addEntry('<?=$dateStr?>')">
          <div class="daynum"><?=$i?></div>
          <div class="entries" onclick="event.stopPropagation();">
            <?php foreach ($entries as $e): ?>
              <div class="entry">
                <div class="text"><?=htmlspecialchars($e['text'])?></div>
                <a class="del" href="?delete_entry=<?=$e['id']?>&month=<?=$currentMonth?>" title="Delete">×</a>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endfor; ?>
    </div>
  </div>

  <!-- Sidebar -->
  <div id="sidebar">
    <div id="notes-section">
      <h3 class="header">General Notes</h3>
      <form id="notes-form" method="POST">
        <textarea name="general_notes"><?=$general_notes?></textarea>
        <button type="submit">Save Notes</button>
      </form>
    </div>

    <div id="reminders-section">
      <h3 class="header">Reminders</h3>
      <form method="POST" style="flex:none;">
        <input type="text" name="reminder" placeholder="Add reminder" style="width:100%; font-size:13px;">
        <input type="hidden" name="current_month" value="<?=htmlspecialchars($currentMonth)?>">
        <button type="submit" style="width:100%;">Add</button>
      </form>

      <ul>
        <?php foreach ($reminders as $r): ?>
          <li>
            <div class="reminder">
              <div class="text"><?=htmlspecialchars($r['text'])?></div>
              <a class="del" href="?delete_reminder=<?=$r['id']?>&month=<?=$currentMonth?>" title="Delete">×</a>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<form id="entryForm" method="POST" style="display:none;">
  <input type="hidden" name="calendar_date" id="calendar_date">
  <input type="hidden" name="calendar_entry_text" id="calendar_entry_text">
  <input type="hidden" name="current_month" value="<?=htmlspecialchars($currentMonth)?>">
</form>

<script>
function addEntry(date){
  var text = prompt("Add entry for " + date);
  if (text !== null) {
    text = text.trim();
    if (text.length === 0) return;
    document.getElementById('calendar_date').value = date;
    document.getElementById('calendar_entry_text').value = text;
    document.getElementById('entryForm').submit();
  }
}
</script>

</body>
</html>

