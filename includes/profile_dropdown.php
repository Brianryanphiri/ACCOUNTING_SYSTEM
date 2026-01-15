<?php
// profile_dropdown.php - Include this in your pages

// Check if user is logged in and data is available
if (!isset($_SESSION['user_id']) || !isset($header_user_data)) {
    return;
}

$user = $header_user_data;

// Get profile picture URL
$profile_pic_url = getProfilePictureUrl($user['profile_picture'] ?? '');

// Get user initials for fallback
$initials = '';
if (!empty($user['first_name']) && !empty($user['last_name'])) {
    $initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
} else {
    $initials = strtoupper(substr($user['username'], 0, 2));
}

$display_name = !empty($user['first_name']) ? $user['first_name'] . ' ' . $user['last_name'] : $user['username'];
?>

<div class="relative">
    <button onclick="toggleProfileMenu()"
        class="flex items-center gap-2 border border-gray-300 px-3 py-2 rounded-lg hover:bg-gray-100">
        <div class="user-avatar">
            <?php if (!empty($profile_pic_url)): ?>
                <img src="<?php echo htmlspecialchars($profile_pic_url); ?>" 
                     alt="Profile Picture"
                     class="profile-avatar-img"
                     onerror="handleProfileImageError(this, '<?php echo addslashes($initials); ?>')">
            <?php else: ?>
                <div class="avatar-initials">
                    <?php echo htmlspecialchars($initials); ?>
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
            <p class="text-xs text-gray-500 truncate"><?php echo htmlspecialchars($user['email']); ?></p>
        </div>
        <div class="py-1">
            <a href="../modules/profile/view_profile.php"
                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
            </a>
            <a href="../modules/profile/edit_profile.php"
                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
            </a>
            <a href="../modules/profile/change_password.php"
                class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                <i class="fas fa-key mr-3 text-gray-400"></i> Change Password
            </a>
            <div class="border-t my-1"></div>
            <a href="../auth/logout.php" class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
                <i class="fas fa-sign-out-alt mr-3"></i> Log out
            </a>
        </div>
    </div>
</div>

<script>
    function toggleProfileMenu() {
        const menu = document.getElementById('profileMenu');
        menu.classList.toggle('hidden');
    }

    // Handle profile image loading errors
    function handleProfileImageError(img, initials) {
        // Hide the broken image
        img.style.display = 'none';
        
        // Get the parent container
        const parent = img.parentElement;
        
        // Create and insert initials fallback
        const initialsDiv = document.createElement('div');
        initialsDiv.className = 'avatar-initials';
        initialsDiv.textContent = initials;
        
        parent.appendChild(initialsDiv);
    }

    document.addEventListener('click', function (event) {
        const profileMenu = document.getElementById('profileMenu');
        const profileButton = document.querySelector('[onclick="toggleProfileMenu()"]');

        if (profileMenu && profileButton) {
            if (!profileMenu.contains(event.target) && !profileButton.contains(event.target)) {
                profileMenu.classList.add('hidden');
            }
        }
    });
</script>