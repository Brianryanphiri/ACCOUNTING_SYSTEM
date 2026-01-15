<?php
session_start();
require_once '../../includes/db_connect.php';
require_once '../../includes/header.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../auth/login.php');
    exit;
}

// Fetch user data
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if (!$user) {
    die("User not found");
}

// Countries list for dropdown
$countries = [
    'US' => 'United States',
    'CA' => 'Canada',
    'UK' => 'United Kingdom',
    'AU' => 'Australia',
    'IN' => 'India',
    'KE' => 'Kenya',
    'TZ' => 'Tanzania',
    'ZA' => 'South Africa',
    'MW' => 'Malawi',
    // Add more countries as needed
];

// Timezones list
$timezones = [
    'UTC',
    'Africa/Blantyre',
    'Africa/Maputo',
    'Africa/Johannesburg',
    'Africa/Nairobi',
    'Europe/London',
    'America/New_York',
    'Asia/Kolkata'
];

// Set page variables
$page_title = "Edit Profile - " . ($user['first_name'] ?? '') . " " . ($user['last_name'] ?? '');
$page_section = "profile";
?>

<style>
    .edit-profile-container {
        max-width: 800px;
        margin: 0 auto;
    }
    
    .form-group {
        margin-bottom: 1.5rem;
    }
    
    .form-label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
        color: #374151;
    }
    
    .form-input {
        width: 100%;
        padding: 0.75rem;
        border: 1px solid #d1d5db;
        border-radius: 0.5rem;
        font-size: 0.875rem;
        transition: all 0.2s;
    }
    
    .form-input:focus {
        outline: none;
        border-color: #3b82f6;
        box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1rem;
    }
    
    .form-section {
        background: white;
        border-radius: 0.75rem;
        border: 1px solid #e5e7eb;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }
    
    .form-section-title {
        font-size: 1.125rem;
        font-weight: 600;
        color: #111827;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
</style>
</head>

<body class="flex bg-gray-50">

<?php require_once '../../includes/sidebar.php'; ?>

<div class="flex-1 flex flex-col">
    
    <!-- Top Header -->
    <div class="h-16 bg-white border-b border-gray-200 flex items-center justify-between px-6">
        <div class="flex items-center gap-4">
            <a href="view_profile.php" class="flex items-center text-gray-600 hover:text-gray-800">
                <i class="fas fa-arrow-left mr-2"></i> Back to Profile
            </a>
        </div>
        <div class="flex items-center gap-4">
            <?php 
            // Include profile dropdown directly here
            if (isset($_SESSION['user_id'])) {
                $user_id = $_SESSION['user_id'];
                $stmt = $conn->prepare("SELECT username, email, first_name, last_name, profile_picture FROM users WHERE id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $user_data = $result->fetch_assoc();
                
                if ($user_data) {
                    $display_name = !empty($user_data['first_name']) ? $user_data['first_name'] . ' ' . $user_data['last_name'] : $user_data['username'];
                    ?>
                    <div class="relative">
                        <button onclick="toggleProfileMenu()"
                            class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
                            <div class="user-avatar">
                                <?php if (!empty($user_data['profile_picture'])): ?>
                                    <img src="<?php echo htmlspecialchars($user_data['profile_picture']); ?>" 
                                         alt="Profile Picture">
                                <?php else: ?>
                                    <div class="avatar-initials">
                                        <?php 
                                        $initials = '';
                                        if (!empty($user_data['first_name']) && !empty($user_data['last_name'])) {
                                            $initials = strtoupper(substr($user_data['first_name'], 0, 1) . substr($user_data['last_name'], 0, 1));
                                        } else {
                                            $initials = strtoupper(substr($user_data['username'], 0, 2));
                                        }
                                        echo $initials;
                                        ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <span class="text-sm font-medium"><?php echo htmlspecialchars($display_name); ?></span>
                            <i class="fas fa-chevron-down text-xs text-gray-500"></i>
                        </button>
                        <div id="profileMenu"
                            class="hidden absolute right-0 mt-2 w-48 bg-white border border-gray-200 rounded-lg shadow-lg z-10">
                            <div class="px-4 py-3 border-b">
                                <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($display_name); ?></p>
                                <p class="text-xs text-gray-500 truncate"><?php echo htmlspecialchars($user_data['email'] ?? ''); ?></p>
                            </div>
                            <div class="py-1">
                                <a href="view_profile.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                                </a>
                                <a href="edit_profile.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                                </a>
                                <a href="change_password.php" class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                    <i class="fas fa-key mr-3 text-gray-400"></i> Change Password
                                </a>
                                <div class="border-t my-1"></div>
                                <a href="../../auth/logout.php" class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                                    <i class="fas fa-sign-out-alt mr-3"></i> Log out
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php
                }
            }
            ?>
        </div>
    </div>

    <!-- Main Content -->
    <main class="flex-1 overflow-y-auto p-6">
        <div class="edit-profile-container">
            
            <!-- Form Header -->
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-gray-800 mb-2">Edit Profile</h1>
                <p class="text-gray-600">Update your personal and professional information</p>
            </div>
            
            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle text-green-500 mr-3"></i>
                        <span class="text-green-800"><?php echo $_SESSION['success_message']; ?></span>
                    </div>
                </div>
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>
            
            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle text-red-500 mr-3"></i>
                        <span class="text-red-800"><?php echo $_SESSION['error_message']; ?></span>
                    </div>
                </div>
                <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>
            
            <!-- Edit Form -->
            <form action="update_profile.php" method="POST" class="space-y-6">
                
                <!-- Personal Information Section -->
                <div class="form-section">
                    <h2 class="form-section-title">
                        <i class="fas fa-user text-blue-600"></i>
                        Personal Information
                    </h2>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">First Name</label>
                            <input type="text" 
                                   name="first_name" 
                                   value="<?php echo htmlspecialchars($user['first_name'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="Enter first name">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Last Name</label>
                            <input type="text" 
                                   name="last_name" 
                                   value="<?php echo htmlspecialchars($user['last_name'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="Enter last name">
                        </div>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Email Address *</label>
                            <input type="email" 
                                   name="email" 
                                   value="<?php echo htmlspecialchars($user['email']); ?>"
                                   class="form-input"
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <input type="tel" 
                                   name="phone" 
                                   value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="+265 xxx xxx xxx">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Date of Birth</label>
                        <input type="date" 
                               name="date_of_birth" 
                               value="<?php echo htmlspecialchars($user['date_of_birth'] ?? ''); ?>"
                               class="form-input">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Bio</label>
                        <textarea name="bio" 
                                  rows="3" 
                                  class="form-input"
                                  placeholder="Tell us about yourself..."><?php echo htmlspecialchars($user['bio'] ?? ''); ?></textarea>
                    </div>
                </div>
                
                <!-- Address Information Section -->
                <div class="form-section">
                    <h2 class="form-section-title">
                        <i class="fas fa-home text-green-600"></i>
                        Address Information
                    </h2>
                    
                    <div class="form-group">
                        <label class="form-label">Address</label>
                        <textarea name="address" 
                                  rows="2" 
                                  class="form-input"
                                  placeholder="Street address, P.O. box, company name, c/o"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">City</label>
                            <input type="text" 
                                   name="city" 
                                   value="<?php echo htmlspecialchars($user['city'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="City">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">State/Province</label>
                            <input type="text" 
                                   name="state" 
                                   value="<?php echo htmlspecialchars($user['state'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="State or province">
                        </div>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Country</label>
                            <select name="country" class="form-input">
                                <option value="">Select Country</option>
                                <?php foreach ($countries as $code => $name): ?>
                                    <option value="<?php echo $code; ?>"
                                        <?php echo ($user['country'] ?? '') == $code ? 'selected' : ''; ?>>
                                        <?php echo $name; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Postal Code</label>
                            <input type="text" 
                                   name="postal_code" 
                                   value="<?php echo htmlspecialchars($user['postal_code'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="Postal/ZIP code">
                        </div>
                    </div>
                </div>
                
                <!-- Professional Information Section -->
                <div class="form-section">
                    <h2 class="form-section-title">
                        <i class="fas fa-briefcase text-purple-600"></i>
                        Professional Information
                    </h2>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Company Name</label>
                            <input type="text" 
                                   name="company_name" 
                                   value="<?php echo htmlspecialchars($user['company_name'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="Company name">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Department</label>
                            <input type="text" 
                                   name="department" 
                                   value="<?php echo htmlspecialchars($user['department'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="Department">
                        </div>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Position/Title</label>
                            <input type="text" 
                                   name="position" 
                                   value="<?php echo htmlspecialchars($user['position'] ?? ''); ?>"
                                   class="form-input"
                                   placeholder="Your position">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Hire Date</label>
                            <input type="date" 
                                   name="hire_date" 
                                   value="<?php echo htmlspecialchars($user['hire_date'] ?? ''); ?>"
                                   class="form-input">
                        </div>
                    </div>
                </div>
                
                <!-- Account Settings Section -->
                <div class="form-section">
                    <h2 class="form-section-title">
                        <i class="fas fa-cog text-yellow-600"></i>
                        Account Settings
                    </h2>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Theme Preference</label>
                            <select name="theme_preference" class="form-input">
                                <option value="light" <?php echo ($user['theme_preference'] ?? 'light') == 'light' ? 'selected' : ''; ?>>Light</option>
                                <option value="dark" <?php echo ($user['theme_preference'] ?? 'light') == 'dark' ? 'selected' : ''; ?>>Dark</option>
                                <option value="auto" <?php echo ($user['theme_preference'] ?? 'light') == 'auto' ? 'selected' : ''; ?>>Auto</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Language</label>
                            <select name="language" class="form-input">
                                <option value="en" <?php echo ($user['language'] ?? 'en') == 'en' ? 'selected' : ''; ?>>English</option>
                                <option value="sw" <?php echo ($user['language'] ?? 'en') == 'sw' ? 'selected' : ''; ?>>Swahili</option>
                                <option value="ny" <?php echo ($user['language'] ?? 'en') == 'ny' ? 'selected' : ''; ?>>Chichewa</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Timezone</label>
                        <select name="timezone" class="form-input">
                            <option value="">Select Timezone</option>
                            <?php foreach ($timezones as $timezone): ?>
                                <option value="<?php echo $timezone; ?>"
                                    <?php echo ($user['timezone'] ?? 'UTC') == $timezone ? 'selected' : ''; ?>>
                                    <?php echo $timezone; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label flex items-center">
                                <input type="checkbox" 
                                       name="email_notifications" 
                                       value="1"
                                       class="mr-2"
                                       <?php echo ($user['email_notifications'] ?? 1) ? 'checked' : ''; ?>>
                                Email Notifications
                            </label>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label flex items-center">
                                <input type="checkbox" 
                                       name="sms_notifications" 
                                       value="1"
                                       class="mr-2"
                                       <?php echo ($user['sms_notifications'] ?? 0) ? 'checked' : ''; ?>>
                                SMS Notifications
                            </label>
                        </div>
                    </div>
                </div>
                
                <!-- Form Actions -->
                <div class="flex justify-end gap-3 pt-6 border-t">
                    <a href="view_profile.php" 
                       class="px-6 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 font-medium">
                        Cancel
                    </a>
                    <button type="submit" 
                            class="px-6 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 font-medium">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </main>
</div>

<script>
    // Form validation
    document.querySelector('form').addEventListener('submit', function(e) {
        const email = document.querySelector('input[name="email"]');
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        
        if (!emailRegex.test(email.value)) {
            e.preventDefault();
            alert('Please enter a valid email address');
            email.focus();
        }
    });
</script>

<?php require_once '../../includes/footer.php'; ?>