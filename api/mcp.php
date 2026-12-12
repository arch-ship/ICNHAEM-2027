<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Mcp-Session-Id');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$tools = [
    [
        'name'        => 'get_conference_overview',
        'description' => 'Returns ICNHAEM-2027 conference name, dates, venue, dedication, and official URLs.',
        'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
    ],
    [
        'name'        => 'get_important_dates',
        'description' => 'Returns all official ICNHAEM-2027 abstract submission, notification, and conference dates.',
        'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
    ],
    [
        'name'        => 'get_registration_fees',
        'description' => 'Returns ICNHAEM-2027 registration fee categories and amounts in INR.',
        'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
    ],
    [
        'name'        => 'get_thematic_tracks',
        'description' => 'Returns the four official scientific thematic tracks and subtopics of ICNHAEM-2027.',
        'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
    ],
    [
        'name'        => 'get_contact_information',
        'description' => 'Returns official conference contact email, organizing leadership, and BHU venue details.',
        'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
    ],
];

$dataMap = [
    'get_conference_overview' => [
        'name'       => CONF_NAME,
        'full_name'  => CONF_FULL_NAME,
        'dates'      => CONF_DATES,
        'venue'      => CONF_VENUE,
        'dedication' => 'Padma Shri Prof. O. N. Srivastava (31.12.1942 - 24.04.2021)',
        'urls'       => [
            'home'         => 'https://icnhaem2027.com/',
            'about'        => 'https://icnhaem2027.com/about',
            'abstract'     => 'https://icnhaem2027.com/abstract',
            'registration' => 'https://icnhaem2027.com/registration',
            'faq'          => 'https://icnhaem2027.com/faq',
            'portal'       => 'https://icnhaem2027.com/portal',
            'contact'      => 'https://icnhaem2027.com/contact',
            'terms'        => 'https://icnhaem2027.com/terms',
        ],
    ],
    'get_important_dates' => [
        ['milestone' => 'Abstract Submission Opens',  'date' => '2026-12-08'],
        ['milestone' => 'Abstract Closing Date',      'date' => '2027-01-30'],
        ['milestone' => 'Intimation of Acceptance',   'date' => '2027-02-04'],
        ['milestone' => 'Registration Deadline',      'date' => 'To Be Announced'],
        ['milestone' => 'ICNHAEM-2027 Conference',    'date' => '2027-03-18 to 2027-03-20'],
    ],
    'get_registration_fees' => [
        ['category' => 'Faculty',      'currency' => 'INR', 'amount' => 5000, 'display' => 'Rs. 5,000/-'],
        ['category' => 'Post Doc.',    'currency' => 'INR', 'amount' => 3000, 'display' => 'Rs. 3,000/-'],
        ['category' => 'PhD Students', 'currency' => 'INR', 'amount' => 2500, 'display' => 'Rs. 2,500/-', 'notes' => 'Valid student ID required'],
    ],
    'get_thematic_tracks' => [
        ['track' => 'Track 01', 'title' => 'Nanomaterials for Energy and Functional Applications'],
        ['track' => 'Track 02', 'title' => 'Hydrogen Generation, Storage and Utilization'],
        ['track' => 'Track 03', 'title' => 'Advanced Energy Materials and Storage Devices'],
        ['track' => 'Track 04', 'title' => 'Emerging and Sustainable Energy Technologies'],
    ],
    'get_contact_information' => [
        'email' => SITE_EMAIL,
        'venue' => CONF_VENUE,
        'leadership' => [
            ['role' => 'Convener',             'name' => 'Dr. Anchal Srivastava',   'affiliation' => 'BHU, Varanasi'],
            ['role' => 'Co-Convener',          'name' => 'Dr. M. A. Shaz',          'affiliation' => 'BHU, Varanasi'],
            ['role' => 'Organizing Secretary', 'name' => 'Dr. Sterlin Leo Hudson',  'affiliation' => 'BHU, Varanasi', 'phones' => ['+91-88254 81467', '+91-94868 60214']],
            ['role' => 'Organizing Secretary', 'name' => 'Dr. Ashish Bhatnagar',    'affiliation' => 'JIIT, Noida',   'phones' => ['+91-73559 03963']],
        ],
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'name'            => 'icnhaem2027-conference-mcp',
        'version'         => '1.0.0',
        'protocolVersion' => '2025-03-26',
        'serverCard'      => 'https://icnhaem2027.com/.well-known/mcp/server-card.json',
        'tools'           => array_map(fn($t) => $t['name'], $tools),
    ]);
    exit;
}

$raw = file_get_contents('php://input');
$req = json_decode((string)$raw, true);
if (!is_array($req) || empty($req['method'])) {
    http_response_code(400);
    echo json_encode(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Invalid JSON-RPC request.']]);
    exit;
}

$id     = $req['id'] ?? null;
$method = (string)$req['method'];

if ($method === 'notifications/initialized') {
    http_response_code(202);
    exit;
}
if ($method === 'ping') {
    echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => new stdClass()]);
    exit;
}
if ($method === 'initialize') {
    echo json_encode([
        'jsonrpc' => '2.0',
        'id'      => $id,
        'result'  => [
            'protocolVersion' => '2025-03-26',
            'capabilities'    => ['tools' => ['listChanged' => false]],
            'serverInfo'      => ['name' => 'icnhaem2027-conference-mcp', 'version' => '1.0.0'],
        ],
    ]);
    exit;
}
if ($method === 'tools/list') {
    echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => ['tools' => $tools]]);
    exit;
}
if ($method === 'tools/call') {
    $toolName = (string)($req['params']['name'] ?? '');
    if (!isset($dataMap[$toolName])) {
        echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32602, 'message' => 'Unknown tool: ' . $toolName]]);
        exit;
    }
    echo json_encode([
        'jsonrpc' => '2.0',
        'id'      => $id,
        'result'  => [
            'content' => [
                ['type' => 'text', 'text' => json_encode($dataMap[$toolName], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)],
            ],
            'isError' => false,
        ],
    ]);
    exit;
}

echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => -32601, 'message' => 'Method not found.']]);
