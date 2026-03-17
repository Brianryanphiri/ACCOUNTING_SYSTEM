<?php
// includes/functions.php

// Profile picture function
if (!function_exists('getProfilePictureUrl')) {
    /**
     * Get the URL for a user's profile picture
     * 
     * @param string $profile_pic The profile picture filename
     * @return string The full URL to the profile picture or empty string if not found
     */
    function getProfilePictureUrl($profile_pic)
    {
        if (empty($profile_pic)) {
            return '';
        }

        // Clean the filename
        $profile_pic = basename($profile_pic);

        // Check if file exists using PROFILE_PIC_DIR constant
        $full_path = PROFILE_PIC_DIR . $profile_pic;

        if (file_exists($full_path)) {
            return PROFILE_PIC_URL . $profile_pic;
        }

        return '';
    }
}

// User initials function
if (!function_exists('getUserInitials')) {
    /**
     * Get user initials from first and last name
     * 
     * @param array $user User data array containing first_name, last_name, and/or username
     * @return string Uppercase initials (2 characters)
     */
    function getUserInitials($user)
    {
        if (!empty($user['first_name']) && !empty($user['last_name'])) {
            return strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1));
        } elseif (!empty($user['username'])) {
            return strtoupper(substr($user['username'], 0, 2));
        }
        return '??';
    }
}

// Display name function
if (!function_exists('getDisplayName')) {
    /**
     * Get the display name for a user
     * 
     * @param array $user User data array containing first_name, last_name, and/or username
     * @return string The formatted display name
     */
    function getDisplayName($user)
    {
        if (!empty($user['first_name']) && !empty($user['last_name'])) {
            return $user['first_name'] . ' ' . $user['last_name'];
        } elseif (!empty($user['username'])) {
            return $user['username'];
        }
        return 'User';
    }
}