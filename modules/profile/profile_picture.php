<?php
session_start();
require_once '../../includes/db_connect.php';
require_once '../../includes/header.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../auth/login.php');
    exit;
}

// Fetch user data using MySQLi
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT profile_picture, first_name, last_name, username FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

// Set page variables
$page_title = "Update Profile Picture";
$page_section = "profile";
?>

<style>
    .profile-picture-container {
        max-width: 600px;
        margin: 0 auto;
    }

    .current-picture {
        width: 200px;
        height: 200px;
        border-radius: 50%;
        margin: 0 auto 2rem;
        overflow: hidden;
        border: 4px solid white;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    }

    .current-picture img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .upload-area {
        border: 2px dashed #d1d5db;
        border-radius: 1rem;
        padding: 3rem;
        text-align: center;
        background: #f9fafb;
        cursor: pointer;
        transition: all 0.3s;
        margin-bottom: 2rem;
    }

    .upload-area:hover {
        border-color: #3b82f6;
        background: #eff6ff;
    }

    .upload-area.dragover {
        border-color: #3b82f6;
        background: #dbeafe;
    }

    .file-input {
        display: none;
    }

    .preview-container {
        display: none;
        text-align: center;
        margin-bottom: 2rem;
    }

    .preview-image {
        max-width: 200px;
        max-height: 200px;
        border-radius: 50%;
        margin: 0 auto 1rem;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
    }

    .requirements {
        background: #f9fafb;
        border-radius: 0.75rem;
        padding: 1.5rem;
        margin-top: 2rem;
    }

    .user-avatar {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 14px;
    }

    .user-avatar img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .avatar-initials {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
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
                                    <p class="text-sm font-medium text-gray-800"><?php echo htmlspecialchars($display_name); ?>
                                    </p>
                                    <p class="text-xs text-gray-500 truncate">
                                        <?php echo htmlspecialchars($user_data['email'] ?? ''); ?></p>
                                </div>
                                <div class="py-1">
                                    <a href="view_profile.php"
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-user mr-3 text-gray-400"></i> My Profile
                                    </a>
                                    <a href="edit_profile.php"
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-edit mr-3 text-gray-400"></i> Edit Profile
                                    </a>
                                    <a href="change_password.php"
                                        class="flex items-center px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                        <i class="fas fa-key mr-3 text-gray-400"></i> Change Password
                                    </a>
                                    <div class="border-t my-1"></div>
                                    <a href="../../auth/logout.php"
                                        class="flex items-center px-4 py-2 text-sm text-red-600 hover:bg-gray-100">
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
            <div class="profile-picture-container">

                <!-- Page Header -->
                <div class="mb-8 text-center">
                    <h1 class="text-3xl font-bold text-gray-800 mb-2">Update Profile Picture</h1>
                    <p class="text-gray-600">Upload a new profile picture</p>
                </div>

                <!-- Current Picture -->
                <div class="current-picture">
                    <?php if (!empty($user['profile_picture'])): ?>
                        <img src="<?php echo htmlspecialchars($user['profile_picture']); ?>" alt="Current Profile Picture"
                            id="currentImage">
                    <?php else: ?>
                        <div
                            class="w-full h-full bg-gradient-to-br from-blue-400 to-purple-600 flex items-center justify-center">
                            <span class="text-white text-5xl font-bold" id="currentInitials">
                                <?php
                                $initials = '';
                                if (!empty($user['first_name']) && !empty($user['last_name'])) {
                                    $initials = strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
                                } elseif (!empty($user['username'])) {
                                    $initials = strtoupper(substr($user['username'], 0, 2));
                                } else {
                                    $initials = '??';
                                }
                                echo $initials;
                                ?>
                            </span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Upload Form -->
                <form action="upload_picture.php" method="POST" enctype="multipart/form-data" id="uploadForm">

                    <!-- Upload Area -->
                    <div class="upload-area" id="uploadArea">
                        <div class="flex flex-col items-center">
                            <i class="fas fa-cloud-upload-alt text-4xl text-gray-400 mb-4"></i>
                            <p class="text-lg font-medium text-gray-700 mb-2">Drop your image here, or click to browse
                            </p>
                            <p class="text-sm text-gray-500 mb-4">Supports JPG, PNG, GIF, WebP up to 5MB</p>
                            <button type="button" onclick="document.getElementById('profilePicture').click()"
                                class="px-6 py-2 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 font-medium">
                                Browse Files
                            </button>
                        </div>
                        <input type="file" name="profile_picture" id="profilePicture" class="file-input"
                            accept=".jpg,.jpeg,.png,.gif,.webp">
                    </div>

                    <!-- Preview Container -->
                    <div class="preview-container" id="previewContainer">
                        <h3 class="font-medium text-gray-700 mb-4">Preview:</h3>
                        <img id="previewImage" class="preview-image">
                        <button type="button" onclick="removePreview()"
                            class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 text-sm font-medium">
                            <i class="fas fa-times mr-2"></i> Remove
                        </button>
                    </div>

                    <!-- Requirements -->
                    <div class="requirements">
                        <h4 class="font-medium text-gray-800 mb-3">Image Requirements:</h4>
                        <ul class="space-y-2 text-sm text-gray-600">
                            <li class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mr-2 mt-0.5"></i>
                                Maximum file size: 5MB
                            </li>
                            <li class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mr-2 mt-0.5"></i>
                                Supported formats: JPG, PNG, GIF, WebP
                            </li>
                            <li class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mr-2 mt-0.5"></i>
                                Recommended dimensions: 400x400 pixels
                            </li>
                            <li class="flex items-start">
                                <i class="fas fa-check-circle text-green-500 mr-2 mt-0.5"></i>
                                Square images work best for profile pictures
                            </li>
                        </ul>
                    </div>

                    <!-- Form Actions -->
                    <div class="flex justify-end gap-3 pt-6 mt-6">
                        <a href="view_profile.php"
                            class="px-6 py-2.5 border border-gray-300 rounded-lg hover:bg-gray-50 font-medium">
                            Cancel
                        </a>
                        <button type="submit" id="submitBtn"
                            class="px-6 py-2.5 bg-gradient-to-r from-blue-600 to-blue-700 text-white rounded-lg hover:opacity-90 font-medium disabled:opacity-50 disabled:cursor-not-allowed"
                            disabled>
                            <i class="fas fa-upload mr-2"></i> Upload Picture
                        </button>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script>
        // Initialize variables
        let selectedFile = null;
        const uploadArea = document.getElementById('uploadArea');
        const fileInput = document.getElementById('profilePicture');
        const previewContainer = document.getElementById('previewContainer');
        const previewImage = document.getElementById('previewImage');
        const submitBtn = document.getElementById('submitBtn');

        // Define functions in the global scope
        window.previewImage = function (event) {
            const file = event.target.files[0];

            if (!file) return;

            // Check file size (5MB limit)
            if (file.size > 5 * 1024 * 1024) {
                alert('File size must be less than 5MB');
                fileInput.value = '';
                return;
            }

            // Check file type
            const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
            if (!validTypes.includes(file.type)) {
                alert('Please upload a valid image file (JPG, PNG, GIF, WebP)');
                fileInput.value = '';
                return;
            }

            selectedFile = file;

            const reader = new FileReader();
            reader.onload = function (e) {
                previewImage.src = e.target.result;
                previewContainer.style.display = 'block';
                submitBtn.disabled = false;
            };
            reader.readAsDataURL(file);
        };

        window.removePreview = function () {
            previewContainer.style.display = 'none';
            fileInput.value = '';
            selectedFile = null;
            submitBtn.disabled = true;
        };

        // Drag and drop functionality
        uploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        });

        uploadArea.addEventListener('dragleave', () => {
            uploadArea.classList.remove('dragover');
        });

        uploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.classList.remove('dragover');

            if (e.dataTransfer.files.length) {
                fileInput.files = e.dataTransfer.files;
                previewImage({ target: fileInput });
            }
        });

        // Toggle profile menu
        function toggleProfileMenu() {
            const menu = document.getElementById('profileMenu');
            menu.classList.toggle('hidden');
        }

        // Close menu when clicking outside
        document.addEventListener('click', function (event) {
            const profileMenu = document.getElementById('profileMenu');
            const profileButton = document.querySelector('[onclick="toggleProfileMenu()"]');

            if (!profileMenu.contains(event.target) && !profileButton.contains(event.target)) {
                profileMenu.classList.add('hidden');
            }
        });

        // Add event listener for file input change
        fileInput.addEventListener('change', window.previewImage);

        // Form validation
        document.getElementById('uploadForm').addEventListener('submit', function (e) {
            if (!selectedFile) {
                e.preventDefault();
                alert('Please select an image file');
                return;
            }
        });
    </script>

    <?php require_once '../../includes/footer.php'; ?>