<?php
// modules/collaboration/calendar/availability.php
// Show user availability

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../../../includes/db_connect.php';

$user_id = isset($_GET['user']) ? (int) $_GET['user'] : 0;

// Get user info
$user_stmt = $conn->prepare("
    SELECT u.id, u.username, u.first_name, u.last_name, u.email,
           d.name as department_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    WHERE u.id = ? AND u.status = 'active'
");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_result = $user_stmt->get_result();
$user = $user_result->fetch_assoc();

if (!$user) {
    die('User not found');
}

// Get user's schedule
$schedule_stmt = $conn->prepare("
    SELECT 
        m.title,
        m.start_time,
        m.end_time,
        m.location,
        m.meeting_type,
        mr.response
    FROM meetings m
    LEFT JOIN meeting_participants mp ON m.id = mp.meeting_id
    LEFT JOIN meeting_responses mr ON m.id = mr.meeting_id AND mr.user_id = ?
    WHERE mp.user_id = ? 
    AND m.status = 'scheduled'
    AND m.start_time >= CURDATE()
    AND m.start_time <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
    ORDER BY m.start_time ASC
");
$schedule_stmt->bind_param("ii", $user_id, $user_id);
$schedule_stmt->execute();
$schedule_result = $schedule_stmt->get_result();

$schedule = [];
while ($row = $schedule_result->fetch_assoc()) {
    $schedule[] = $row;
}

// Calculate free/busy times
$busy_slots = [];
foreach ($schedule as $event) {
    $busy_slots[] = [
        'start' => $event['start_time'],
        'end' => $event['end_time'],
        'title' => $event['title'],
        'type' => $event['meeting_type']
    ];
}

// Get working hours (default 9-5)
$working_hours = [
    'start' => '09:00',
    'end' => '17:00',
    'days' => [1, 2, 3, 4, 5] // Monday to Friday
];

require_once '../../../includes/header.php';
?>

<div class="min-h-screen bg-gray-50">
    <div class="container mx-auto px-4 py-8">
        <!-- User Info -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <div class="flex items-center gap-4">
                <div
                    class="w-20 h-20 bg-gradient-to-r from-blue-500 to-purple-600 rounded-full flex items-center justify-center text-white text-2xl font-bold">
                    <?php echo strtoupper(substr($user['first_name'] ?? $user['username'], 0, 2)); ?>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-gray-800">
                        <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                    </h1>
                    <p class="text-gray-600">
                        <?php echo htmlspecialchars($user['email']); ?>
                    </p>
                    <?php if (!empty($user['department_name'])): ?>
                        <p class="text-gray-500">
                            <i class="fas fa-building mr-2"></i>
                            <?php echo htmlspecialchars($user['department_name']); ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Availability Calendar -->
        <div class="bg-white rounded-lg shadow p-6 mb-6">
            <h2 class="text-xl font-bold text-gray-800 mb-4">Availability for Next 7 Days</h2>

            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="p-3 text-left text-sm font-medium text-gray-700">Time</th>
                            <?php
                            $days = [];
                            for ($i = 0; $i < 7; $i++) {
                                $date = date('Y-m-d', strtotime("+$i days"));
                                $day_name = date('D', strtotime($date));
                                $day_num = date('j', strtotime($date));
                                $days[] = $date;
                                echo "<th class='p-3 text-center text-sm font-medium text-gray-700'>$day_name<br><span class='text-lg'>$day_num</span></th>";
                            }
                            ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $time_slots = [];
                        $start_hour = 8;
                        $end_hour = 20;

                        for ($hour = $start_hour; $hour < $end_hour; $hour++) {
                            $time_slots[] = sprintf('%02d:00', $hour);
                            $time_slots[] = sprintf('%02d:30', $hour);
                        }

                        foreach ($time_slots as $time_slot):
                            $slot_time = strtotime($time_slot);
                            $slot_hour = date('H', $slot_time);
                            $slot_minute = date('i', $slot_time);
                            ?>
                            <tr>
                                <td class="p-3 text-sm text-gray-600 border-t">
                                    <?php echo date('g:i A', $slot_time); ?>
                                </td>

                                <?php foreach ($days as $day):
                                    $is_working_day = in_array(date('N', strtotime($day)), $working_hours['days']);
                                    $is_working_hour = $slot_hour >= (int) substr($working_hours['start'], 0, 2) &&
                                        $slot_hour < (int) substr($working_hours['end'], 0, 2);

                                    $slot_start = "$day $time_slot:00";
                                    $slot_end = date('Y-m-d H:i:s', strtotime("$slot_start +30 minutes"));

                                    $is_busy = false;
                                    $event_title = '';

                                    foreach ($busy_slots as $busy) {
                                        $busy_start = strtotime($busy['start']);
                                        $busy_end = strtotime($busy['end']);
                                        $slot_start_time = strtotime($slot_start);
                                        $slot_end_time = strtotime($slot_end);

                                        if ($slot_start_time < $busy_end && $slot_end_time > $busy_start) {
                                            $is_busy = true;
                                            $event_title = $busy['title'];
                                            break;
                                        }
                                    }

                                    $cell_class = 'p-3 border-t text-center';
                                    $cell_title = '';

                                    if (!$is_working_day) {
                                        $cell_class .= ' bg-gray-100';
                                        $cell_title = 'Non-working day';
                                    } elseif ($is_busy) {
                                        $cell_class .= ' bg-red-100';
                                        $cell_title = "Busy: $event_title";
                                    } elseif ($is_working_hour) {
                                        $cell_class .= ' bg-green-100';
                                        $cell_title = 'Available';
                                    } else {
                                        $cell_class .= ' bg-gray-50';
                                        $cell_title = 'Outside working hours';
                                    }
                                    ?>
                                    <td class="<?php echo $cell_class; ?>" title="<?php echo htmlspecialchars($cell_title); ?>">
                                        <?php if ($is_busy): ?>
                                            <div class="w-3 h-3 bg-red-500 rounded-full mx-auto"></div>
                                        <?php elseif ($is_working_day && $is_working_hour && !$is_busy): ?>
                                            <div class="w-3 h-3 bg-green-500 rounded-full mx-auto"></div>
                                        <?php else: ?>
                                            <div class="w-3 h-3 bg-gray-300 rounded-full mx-auto"></div>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="flex gap-4 mt-6 text-sm">
                <div class="flex items-center gap-2">
                    <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                    <span>Available</span>
                </div>
                <div class="flex items-center gap-2">
                    <div class="w-3 h-3 bg-red-500 rounded-full"></div>
                    <span>Busy</span>
                </div>
                <div class="flex items-center gap-2">
                    <div class="w-3 h-3 bg-gray-300 rounded-full"></div>
                    <span>Not Available</span>
                </div>
            </div>
        </div>

        <!-- Upcoming Schedule -->
        <div class="bg-white rounded-lg shadow p-6">
            <h2 class="text-xl font-bold text-gray-800 mb-4">Upcoming Schedule</h2>

            <?php if (empty($schedule)): ?>
                <p class="text-gray-500 text-center py-8">No meetings scheduled for the next 7 days</p>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($schedule as $event):
                        $start_time = strtotime($event['start_time']);
                        $end_time = strtotime($event['end_time']);
                        $duration = ($end_time - $start_time) / 60; // in minutes
                        ?>
                        <div class="flex items-start gap-4 p-4 border rounded-lg hover:bg-gray-50">
                            <div class="text-center">
                                <div class="text-sm text-gray-500">
                                    <?php echo date('D', $start_time); ?>
                                </div>
                                <div class="text-lg font-bold text-gray-800">
                                    <?php echo date('j', $start_time); ?>
                                </div>
                                <div class="text-xs text-gray-500">
                                    <?php echo date('M', $start_time); ?>
                                </div>
                            </div>

                            <div class="flex-1">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <h3 class="font-medium text-gray-800">
                                            <?php echo htmlspecialchars($event['title']); ?>
                                        </h3>
                                        <p class="text-sm text-gray-600 mt-1">
                                            <i class="fas fa-clock mr-1"></i>
                                            <?php echo date('g:i A', $start_time); ?> -
                                            <?php echo date('g:i A', $end_time); ?>
                                            (
                                            <?php echo $duration; ?> min)
                                        </p>
                                        <?php if (!empty($event['location'])): ?>
                                            <p class="text-sm text-gray-600 mt-1">
                                                <i class="fas fa-map-marker-alt mr-1"></i>
                                                <?php echo htmlspecialchars($event['location']); ?>
                                            </p>
                                        <?php endif; ?>
                                    </div>

                                    <?php if (!empty($event['response'])): ?>
                                        <span class="px-3 py-1 rounded-full text-xs font-medium <?php
                                        echo $event['response'] === 'accepted' ? 'bg-green-100 text-green-800' :
                                            ($event['response'] === 'tentative' ? 'bg-yellow-100 text-yellow-800' :
                                                'bg-red-100 text-red-800');
                                        ?>">
                                            <?php echo ucfirst($event['response']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <div class="flex items-center gap-2 mt-3">
                                    <span class="text-xs px-2 py-1 bg-blue-100 text-blue-800 rounded">
                                        <?php echo ucfirst(str_replace('_', ' ', $event['meeting_type'])); ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Schedule Meeting Button -->
        <div class="mt-6 text-center">
            <a href="schedule.php?user=<?php echo $user_id; ?>"
                class="inline-flex items-center px-6 py-3 bg-gradient-to-r from-blue-600 to-blue-700 text-white font-medium rounded-lg hover:opacity-90">
                <i class="fas fa-calendar-plus mr-2"></i>
                Schedule Meeting with
                <?php echo htmlspecialchars($user['first_name']); ?>
            </a>
        </div>
    </div>
</div>

<?php require_once '../../../includes/footer.php'; ?>