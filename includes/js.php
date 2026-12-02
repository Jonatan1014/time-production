<!-- Vendor js -->
<script src="assets/js/vendor.min.js"></script>

<!-- Daterangepicker js -->
<script src="assets/vendor/daterangepicker/moment.min.js"></script>
<script src="assets/vendor/daterangepicker/daterangepicker.js"></script>

<!-- Apex Charts js -->
<script src="assets/vendor/apexcharts/apexcharts.min.js"></script>

<!-- Vector Map js -->
<script src="assets/vendor/admin-resources/jquery.vectormap/jquery-jvectormap-1.2.2.min.js"></script>
<script src="assets/vendor/admin-resources/jquery.vectormap/maps/jquery-jvectormap-world-mill-en.js"></script>

<!-- Date picker for forms that use it (user hire date) -->
<script>
    if (window.jQuery && jQuery.fn.daterangepicker) {
        jQuery(function ($) {
            $("#dash-daterange").daterangepicker({ singleDatePicker: true });
        });
    }
</script>

<!-- App js -->
<script src="assets/js/app.min.js"></script>