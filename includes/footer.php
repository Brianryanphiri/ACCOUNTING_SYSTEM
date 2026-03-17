</div> <!-- Close main content wrapper - opened after header.php includes sidebar -->

<script>
    function toggleProfileMenu() {
        const menu = document.getElementById('profileMenu');
        if (menu) {
            menu.classList.toggle('hidden');
        }
    }

    // Close menu when clicking outside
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
</body>

</html>