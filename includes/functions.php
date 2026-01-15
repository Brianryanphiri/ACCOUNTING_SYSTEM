<?php
// includes/functions.php

// Profile picture function
if (!function_exists('getProfilePictureUrl')) {
    function getProfilePictureUrl($profile_pic)
    {
        if (empty($profile_pic)) {
            return '';
        }

        // Clean the filename
        $profile_pic = basename($profile_pic);

        // Base path for profile pictures
        $base_path = '/Mwambo_accounts/uploads/profile_pictures/';

        // Check if file exists
        $full_path = $_SERVER['DOCUMENT_ROOT'] . $base_path . $profile_pic;

        if (file_exists($full_path)) {
            return $base_path . $profile_pic;
        }

        return '';
    }
}

// User initials function
if (!function_exists('getUserInitials')) {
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