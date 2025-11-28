<?php
// Enable error logging for debugging
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/error.log');
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Bot configuration - Using environment variables for security
$BOT_TOKEN = getenv('BOT_TOKEN') ?: 'Place_Your_Token_Here';
$WEBHOOK_URL = getenv('WEBHOOK_URL') ?: '';
define('API_URL', 'https://api.telegram.org/bot' . $BOT_TOKEN . '/');
define('USERS_FILE', 'users.json');
define('ERROR_LOG', 'error.log');

// Initialize bot (set webhook for Render.com)
function initializeBot() {
    global $BOT_TOKEN, $WEBHOOK_URL;
    try {
        if (empty($WEBHOOK_URL)) {
            return ['success' => false, 'message' => 'WEBHOOK_URL not set'];
        }
        
        $webhook_url = $WEBHOOK_URL . '/index.php';
        $result = file_get_contents(API_URL . 'setWebhook?url=' . urlencode($webhook_url));
        return ['success' => true, 'result' => $result];
    } catch (Exception $e) {
        logError("Initialization failed: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// Remove webhook
function removeWebhook() {
    global $BOT_TOKEN;
    try {
        $result = file_get_contents(API_URL . 'deleteWebhook');
        return ['success' => true, 'result' => $result];
    } catch (Exception $e) {
        logError("Remove webhook failed: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// Error logging
function logError($message) {
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents(ERROR_LOG, "[$timestamp] $message\n", FILE_APPEND);
}

// Data management
function loadUsers() {
    try {
        if (!file_exists(USERS_FILE)) {
            file_put_contents(USERS_FILE, json_encode([]));
        }
        $data = file_get_contents(USERS_FILE);
        return json_decode($data, true) ?: [];
    } catch (Exception $e) {
        logError("Load users failed: " . $e->getMessage());
        return [];
    }
}

function saveUsers($users) {
    try {
        file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
        return true;
    } catch (Exception $e) {
        logError("Save users failed: " . $e->getMessage());
        return false;
    }
}

// Message sending with inline keyboard
function sendMessage($chat_id, $text, $keyboard = null) {
    try {
        $data = [
            'chat_id' => $chat_id,
            'text' => $text,
            'parse_mode' => 'HTML'
        ];
        
        if ($keyboard) {
            $data['reply_markup'] = [
                'inline_keyboard' => $keyboard
            ];
        }
        
        $options = [
            'http' => [
                'header' => "Content-type: application/json\r\n",
                'method' => 'POST',
                'content' => json_encode($data)
            ]
        ];
        
        $context = stream_context_create($options);
        $result = file_get_contents(API_URL . 'sendMessage', false, $context);
        return $result;
    } catch (Exception $e) {
        logError("Send message failed: " . $e->getMessage());
        return false;
    }
}

// Answer callback query to remove loading state
function answerCallbackQuery($callback_query_id, $text = '') {
    global $BOT_TOKEN;
    try {
        $data = [
            'callback_query_id' => $callback_query_id,
            'text' => $text
        ];
        
        $options = [
            'http' => [
                'header' => "Content-type: application/json\r\n",
                'method' => 'POST',
                'content' => json_encode($data)
            ]
        ];
        
        $context = stream_context_create($options);
        file_get_contents(API_URL . 'answerCallbackQuery', false, $context);
        return true;
    } catch (Exception $e) {
        logError("Answer callback failed: " . $e->getMessage());
        return false;
    }
}

// Main keyboard
function getMainKeyboard() {
    return [
        [['text' => '💰 Earn', 'callback_data' => 'earn'], ['text' => '💳 Balance', 'callback_data' => 'balance']],
        [['text' => '🏆 Leaderboard', 'callback_data' => 'leaderboard'], ['text' => '👥 Referrals', 'callback_data' => 'referrals']],
        [['text' => '🏧 Withdraw', 'callback_data' => 'withdraw'], ['text' => '❓ Help', 'callback_data' => 'help']]
    ];
}

// Process commands and callbacks
function processUpdate($update) {
    $users = loadUsers();
    
    if (isset($update['message'])) {
        $message = $update['message'];
        $chat_id = $message['chat']['id'];
        $text = trim($message['text'] ?? '');
        $first_name = $message['from']['first_name'] ?? 'User';
        
        // Create new user if doesn't exist
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null,
                'first_name' => $first_name
            ];
        }
        
        if (strpos($text, '/start') === 0) {
            $parts = explode(' ', $text);
            $ref = $parts[1] ?? null;
            
            if ($ref && !$users[$chat_id]['referred_by']) {
                foreach ($users as $id => $user) {
                    if (isset($user['ref_code']) && $user['ref_code'] === $ref && $id != $chat_id) {
                        $users[$chat_id]['referred_by'] = $id;
                        $users[$id]['referrals'] = ($users[$id]['referrals'] ?? 0) + 1;
                        $users[$id]['balance'] = ($users[$id]['balance'] ?? 0) + 50; // Referral bonus
                        sendMessage($id, "🎉 New referral! +50 points bonus!");
                        break;
                    }
                }
            }
            
            $msg = "👋 Welcome <b>{$first_name}</b> to Earning Bot!\n\n";
            $msg .= "💰 Earn points every hour\n";
            $msg .= "👥 Invite friends and earn bonuses\n";
            $msg .= "🏆 Compete on leaderboard\n";
            $msg .= "🏧 Withdraw your earnings\n\n";
            $msg .= "Your referral code: <code>{$users[$chat_id]['ref_code']}</code>";
            
            sendMessage($chat_id, $msg, getMainKeyboard());
        }
        
    } elseif (isset($update['callback_query'])) {
        $callback_query = $update['callback_query'];
        $chat_id = $callback_query['message']['chat']['id'];
        $data = $callback_query['data'];
        $callback_id = $callback_query['id'];
        
        // Answer callback query first
        answerCallbackQuery($callback_id);
        
        if (!isset($users[$chat_id])) {
            $users[$chat_id] = [
                'balance' => 0,
                'last_earn' => 0,
                'referrals' => 0,
                'ref_code' => substr(md5($chat_id . time()), 0, 8),
                'referred_by' => null,
                'first_name' => $callback_query['from']['first_name'] ?? 'User'
            ];
        }
        
        switch ($data) {
            case 'earn':
                $now = time();
                $lastEarn = $users[$chat_id]['last_earn'] ?? 0;
                
                if ($now - $lastEarn < 3600) { // 1 hour cooldown
                    $waitTime = 3600 - ($now - $lastEarn);
                    $waitMinutes = ceil($waitTime / 60);
                    sendMessage($chat_id, "⏰ Please wait {$waitMinutes} minutes before earning again!");
                } else {
                    $earnAmount = rand(10, 25);
                    $users[$chat_id]['balance'] += $earnAmount;
                    $users[$chat_id]['last_earn'] = $now;
                    sendMessage($chat_id, "🎉 You earned <b>{$earnAmount}</b> points!\n\n💰 New balance: <b>{$users[$chat_id]['balance']}</b> points");
                }
                break;
                
            case 'balance':
                $balance = $users[$chat_id]['balance'] ?? 0;
                $referrals = $users[$chat_id]['referrals'] ?? 0;
                sendMessage($chat_id, "💳 <b>Your Balance:</b> {$balance} points\n👥 <b>Your Referrals:</b> {$referrals} users");
                break;
                
            case 'leaderboard':
                // Filter out invalid users and sort by balance
                $validUsers = array_filter($users, function($user) {
                    return isset($user['balance']) && isset($user['first_name']);
                });
                
                uasort($validUsers, function($a, $b) {
                    return ($b['balance'] ?? 0) - ($a['balance'] ?? 0);
                });
                
                $leaderboard = "🏆 <b>Top 10 Users:</b>\n\n";
                $count = 0;
                foreach ($validUsers as $id => $user) {
                    if (++$count > 10) break;
                    $name = htmlspecialchars($user['first_name'] ?? 'User');
                    $balance = $user['balance'] ?? 0;
                    $leaderboard .= "{$count}. {$name} - {$balance} points\n";
                }
                
                if ($count === 0) {
                    $leaderboard .= "No users yet!";
                }
                
                sendMessage($chat_id, $leaderboard);
                break;
                
            case 'referrals':
                $refCode = $users[$chat_id]['ref_code'];
                $refCount = $users[$chat_id]['referrals'] ?? 0;
                
                $msg = "👥 <b>Referral System</b>\n\n";
                $msg .= "Your referral code: <code>{$refCode}</code>\n";
                $msg .= "Your referrals: <b>{$refCount}</b> users\n";
                $msg .= "Earn <b>50 points</b> for each referral!\n\n";
                $msg .= "Share this link with friends:\n";
                $msg .= "https://t.me/" . ($_SERVER['HTTP_HOST'] ?? 'your_bot') . "?start={$refCode}";
                
                sendMessage($chat_id, $msg);
                break;
                
            case 'withdraw':
                $balance = $users[$chat_id]['balance'] ?? 0;
                if ($balance < 1000) {
                    sendMessage($chat_id, "❌ Minimum withdrawal: <b>1000 points</b>\n\nYour balance: <b>{$balance} points</b>\n\nKeep earning to reach the minimum!");
                } else {
                    sendMessage($chat_id, "🏧 <b>Withdrawal Request</b>\n\nAmount: <b>{$balance} points</b>\n\nPlease contact admin with your wallet address to process withdrawal.");
                }
                break;
                
            case 'help':
                $helpMsg = "❓ <b>Bot Help Guide</b>\n\n";
                $helpMsg .= "💰 <b>Earn</b> - Collect points every hour (10-25 points)\n";
                $helpMsg .= "💳 <b>Balance</b> - Check your points and referrals\n";
                $helpMsg .= "🏆 <b>Leaderboard</b> - See top users by points\n";
                $helpMsg .= "👥 <b>Referrals</b> - Invite friends and earn 50 points each\n";
                $helpMsg .= "🏧 <b>Withdraw</b> - Cash out (minimum 1000 points)\n\n";
                $helpMsg .= "Start earning now!";
                
                sendMessage($chat_id, $helpMsg);
                break;
        }
    }
    
    // Save users data
    saveUsers($users);
    
    return true;
}

// Main webhook handler
header('Content-Type: application/json');

// Get the input data
$input = file_get_contents('php://input');
$update = json_decode($input, true);

if ($update) {
    // Process the update
    processUpdate($update);
    echo json_encode(['status' => 'success', 'processed' => true]);
} else {
    // Handle direct browser access or webhook setup
    if (isset($_GET['action'])) {
        switch ($_GET['action']) {
            case 'set_webhook':
                $result = initializeBot();
                echo json_encode($result);
                break;
                
            case 'delete_webhook':
                $result = removeWebhook();
                echo json_encode($result);
                break;
                
            case 'info':
                $users = loadUsers();
                echo json_encode([
                    'status' => 'running',
                    'users_count' => count($users),
                    'total_balance' => array_sum(array_column($users, 'balance'))
                ]);
                break;
                
            default:
                echo json_encode(['status' => 'Bot is running!']);
                break;
        }
    } else {
        echo json_encode(['status' => 'Bot is running!', 'method' => 'webhook']);
    }
}
?>