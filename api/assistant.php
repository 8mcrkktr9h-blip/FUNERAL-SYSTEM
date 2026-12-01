<?php
// AI assistant: POST { message, history[] } → { reply }.
// Gemini answers by calling the fixed read-only tools in includes/assistant_tools.php.
session_start();
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../includes/assistant_settings.php';
require_once __DIR__ . '/../includes/assistant_tools.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

const ASSISTANT_FRIENDLY_ERROR = 'Sorry, the assistant is unavailable right now. Please try again in a moment.';

function assistantRespond($status, array $body) {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = new User();
if (!$user->isLoggedIn()) {
    assistantRespond(401, ['error' => 'Please log in again.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    assistantRespond(405, ['error' => 'Method not allowed.']);
}
$pdo = Database::getInstance()->getConnection();
if (!assistantAvailableFor($pdo, $user)) {
    assistantRespond(403, ['error' => 'The assistant is turned off.']);
}
if (!$user->validateCSRFToken((string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
    assistantRespond(403, ['error' => 'Your session expired. Please refresh the page.']);
}

// Per-user rate limit (sliding one-minute window, kept in the session).
$now = time();
$recent = array_values(array_filter($_SESSION['assistant_requests'] ?? [], static function ($t) use ($now) { return $t > $now - 60; }));
if (count($recent) >= AI_ASSISTANT_RATE_LIMIT) {
    assistantRespond(429, ['error' => 'Too many questions in a short time. Please wait a minute.']);
}
$recent[] = $now;
$_SESSION['assistant_requests'] = $recent;
$staffName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff';
$staffId = (int)$_SESSION['user_id'];
// Release the session lock so other pages aren't blocked while Gemini answers.
session_write_close();

$input = json_decode(file_get_contents('php://input'), true);
$message = trim((string)($input['message'] ?? ''));
if ($message === '' || mb_strlen($message) > 1000) {
    assistantRespond(400, ['error' => 'Please type a question (up to 1,000 characters).']);
}
$apiKey = getAssistantApiKey($pdo);
if ($apiKey === '') {
    error_log('Assistant: no API key configured.');
    assistantRespond(503, ['error' => ASSISTANT_FRIENDLY_ERROR]);
}

// Last 10 text turns from the browser; merge same-role neighbours so roles alternate.
$messages = [];
foreach (array_slice(is_array($input['history'] ?? null) ? $input['history'] : [], -10) as $turn) {
    $role = $turn['role'] ?? '';
    $text = trim(mb_substr((string)($turn['content'] ?? ''), 0, 2000));
    if (!in_array($role, ['user', 'assistant'], true) || $text === '') continue;
    $last = count($messages) - 1;
    if ($last >= 0 && $messages[$last]['role'] === $role) {
        $messages[$last]['content'] .= "\n\n" . $text;
    } else {
        $messages[] = ['role' => $role, 'content' => $text];
    }
}
while ($messages && $messages[0]['role'] !== 'user') array_shift($messages);
if ($messages && end($messages)['role'] === 'user') array_pop($messages);
$messages[] = ['role' => 'user', 'content' => $message];

$today = new DateTimeImmutable('now', new DateTimeZone(AI_ASSISTANT_TIMEZONE));
$system = <<<PROMPT
You are the assistant inside the admin system of San Guillermo Funeral Services (St. Peter Chapel). The people talking to you are funeral home staff, not families.

How to answer:
- Answer only from the results of your tools. If the tools don't return the information, say you don't have it. Never invent names, numbers, amounts or dates, and never estimate.
- Reply in the language the staff member used: English, Tagalog, or Bisaya/Cebuano (Taglish and mixed is fine).
- Keep it short: a sentence or two, or a short bulleted list ("- item"). Plain text only, no tables, headings or bold.
- This is a funeral home; refer to the deceased respectfully and gently.
- Money as pesos with two decimals, e.g. ₱1,234.00. Dates like "Oct 26, 2026", times like "2:30 PM".
- If a list was truncated, say how many there are in total and that the page has the full list.

You can only view information. If asked to add, change, delete, pay, approve, schedule or check anything in/out, say you can only look things up and point to the page where they can do it:
Pick-up Registration (reservations), Deceased Registry (records, documents, interment), Scheduling (chapels), Billing & Payments, Inventory, Equipment Movements, Fleet Schedule, Management > Service Packages.

Today is {$today->format('l, M j, Y')}, {$today->format('g:i A')} (Asia/Manila). The staff member is {$staffName}.
PROMPT;

// Tries the main model, then the fallbacks while the error is "busy". Once a model answers,
// the rest of this request sticks with it.
function assistantCallGemini(array $payload, $apiKey) {
    static $models = null;
    if ($models === null) {
        $models = array_values(array_filter(array_map('trim', array_merge([AI_ASSISTANT_MODEL], explode(',', AI_ASSISTANT_FALLBACK_MODELS)))));
    }
    while (true) {
        try {
            $data = assistantCallGeminiModel($models[0], $payload, $apiKey);
            $models = [$models[0]];
            return $data;
        } catch (OverflowException $busy) {
            error_log('Assistant: ' . $models[0] . ' busy, ' . $busy->getMessage());
            array_shift($models);
            if (!$models) {
                throw new DomainException('The assistant is very busy right now. Please try again in a minute.');
            }
        }
    }
}

function assistantCallGeminiModel($model, array $payload, $apiKey) {
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => [
            'content-type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($raw === false) throw new RuntimeException('cURL error: ' . $curlError);
    $data = json_decode($raw, true);
    $reason = $data['error']['status'] ?? '';
    if ($status === 401 || $status === 403 || ($status === 400 && strpos((string)$raw, 'API key') !== false) || $reason === 'UNAUTHENTICATED') {
        error_log('Gemini auth error: ' . mb_substr((string)$raw, 0, 500));
        throw new DomainException('The AI Assistant API key was rejected. An admin needs to enter a valid Gemini key from aistudio.google.com in Management → AI Assistant.');
    }
    if ($status === 429 && stripos((string)$raw, 'quota') !== false && stripos((string)$raw, 'PerDay') !== false) {
        error_log('Gemini daily quota: ' . mb_substr((string)$raw, 0, 500));
        throw new DomainException('The assistant has used up its daily Gemini quota. It will work again tomorrow, or an admin can enable billing at aistudio.google.com.');
    }
    if (in_array($status, [429, 500, 503], true)) {
        throw new OverflowException('HTTP ' . $status . ': ' . mb_substr((string)($data['error']['message'] ?? $raw), 0, 300));
    }
    if ($status !== 200 || !is_array($data)) {
        throw new RuntimeException('Gemini API HTTP ' . $status . ': ' . mb_substr((string)$raw, 0, 500));
    }
    return $data;
}

// Gemini function declarations: same tools, minus JSON-Schema keys Gemini doesn't accept.
function assistantGeminiTools() {
    $declarations = [];
    foreach (assistantToolDefinitions() as $tool) {
        $decl = ['name' => $tool['name'], 'description' => $tool['description']];
        $schema = $tool['input_schema'];
        unset($schema['additionalProperties']);
        if (!empty((array)$schema['properties'])) $decl['parameters'] = $schema;
        $declarations[] = $decl;
    }
    return [['functionDeclarations' => $declarations]];
}

try {
    $tools = assistantGeminiTools();
    $contents = array_map(static function ($m) {
        return ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => [['text' => $m['content']]]];
    }, $messages);
    $reply = null;
    for ($round = 0; $round <= AI_ASSISTANT_MAX_TOOL_ROUNDS; $round++) {
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $contents,
            'tools' => $tools,
            // Last round: no more tools, so the model has to answer with what it has.
            'toolConfig' => ['functionCallingConfig' => ['mode' => $round === AI_ASSISTANT_MAX_TOOL_ROUNDS ? 'NONE' : 'AUTO']],
            'generationConfig' => ['maxOutputTokens' => 2048, 'temperature' => 0.2],
        ];

        $response = assistantCallGemini($payload, $apiKey);
        $candidate = $response['candidates'][0] ?? null;
        $parts = $candidate['content']['parts'] ?? [];
        if (!$candidate || in_array($candidate['finishReason'] ?? '', ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST'], true)) {
            $reply = "Sorry, I can't help with that request.";
            break;
        }

        $calls = array_values(array_filter($parts, static function ($p) { return isset($p['functionCall']); }));
        if (!$calls) {
            $texts = [];
            foreach ($parts as $p) {
                if (isset($p['text']) && empty($p['thought'])) $texts[] = $p['text'];
            }
            $reply = trim(implode('', $texts));
            break;
        }

        // Send the model turn back unchanged (keeps thought signatures), then answer every call in one turn.
        $contents[] = $candidate['content'];
        $results = [];
        foreach ($calls as $p) {
            $name = $p['functionCall']['name'];
            try {
                $result = runAssistantTool($name, is_array($p['functionCall']['args'] ?? null) ? $p['functionCall']['args'] : []);
            } catch (Throwable $e) {
                error_log('Assistant tool ' . $name . ' failed: ' . $e->getMessage());
                $result = ['error' => 'This lookup failed; the data is not available right now.'];
            }
            $results[] = ['functionResponse' => ['name' => $name, 'response' => ['result' => $result]]];
        }
        $contents[] = ['role' => 'user', 'parts' => $results];
    }

    if ($reply === null || $reply === '') {
        error_log('Assistant: no text reply for staff ' . $staffId);
        $reply = "Sorry, I couldn't find an answer to that. Please try asking another way.";
    }
    assistantRespond(200, ['reply' => $reply]);
} catch (DomainException $e) {
    // Setup problem staff can't fix by retrying: say what's wrong.
    error_log('Assistant request failed for staff ' . $staffId . ': ' . $e->getMessage());
    assistantRespond(502, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Assistant request failed for staff ' . $staffId . ': ' . $e->getMessage());
    assistantRespond(502, ['error' => ASSISTANT_FRIENDLY_ERROR]);
}
