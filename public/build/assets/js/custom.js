var swiper = new Swiper(".login_slider", {
    navigation: {
        nextEl: ".swiper-button-next",
        prevEl: ".swiper-button-prev",
    },
});
$(document).ready(function(){
    $(".toggle_table").click(function(){
        $(this).closest("tr").toggleClass("expand");
    });
    $(".postbox_toggle").click(function(){
        $(this).closest(".postbox").toggleClass('closed')
        $(this).closest(".postbox_header").next().toggle();
    });
    $("header .sidebar_toggle").click(function(e){
        e.preventDefault();
        $('aside').addClass('expand');
        $('aside').removeClass('collapsed');
        $('header .sidebar_toggle').removeClass('active');
    });
    $("aside .sidebar_toggle").click(function(e){
        e.preventDefault();
        $('aside').removeClass('expand');
        $('aside').addClass('collapsed');
        $('header .sidebar_toggle').addClass('active');
    });
    $(".menu_toggle").click(function(event){
        // Prevent default if clicking the icon or menu_toggle
        if ($(event.target).is("i, svg")) {
            event.preventDefault();
            $(this).siblings(".sub_menu").slideToggle();
            $(this).closest("li").toggleClass("active");
        }
    });
    var currentUrl = window.location.href; // Get the current page URL
    $(".side_menu a").each(function(){
        if (this.href === currentUrl) {
            //$(this).addClass("active"); // Add class to the matching link
            $(this).closest("li").addClass("active"); // Add class to the closest <li> for styling
        }
    });
    $(".sub_menu a").each(function(){
        if (this.href === currentUrl) {
            //$(this).addClass("active"); // Add class to the matching link
            
            $(this).closest(".sub_menu").parent().addClass("active"); // Add class to the closest <li> for styling
        }
    });

    // tinymce.init({
    //     selector: 'textarea.editor',
    //     plugins: [
    //     // Core editing features
    //     'anchor', 'autolink', 'charmap', 'codesample', 'emoticons', 'image', 'link', 'lists', 'media', 'searchreplace', 'table', 'visualblocks', 'wordcount',
    //     // Your account includes a free trial of TinyMCE premium features
    //     // Try the most popular premium features until Mar 5, 2025:
    //     'checklist', 'mediaembed', 'casechange', 'export', 'formatpainter', 'pageembed', 'a11ychecker', 'tinymcespellchecker', 'permanentpen', 'powerpaste', 'advtable', 'advcode', 'editimage', 'advtemplate', 'ai', 'mentions', 'tinycomments', 'tableofcontents', 'footnotes', 'mergetags', 'autocorrect', 'typography', 'inlinecss', 'markdown','importword', 'exportword', 'exportpdf'
    //     ],
    //     toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | link image media table mergetags | addcomment showcomments | spellcheckdialog a11ycheck typography | align lineheight | checklist numlist bullist indent outdent | emoticons charmap | removeformat',
    //     tinycomments_mode: 'embedded',
    //     tinycomments_author: 'Author name',
    //     mergetags_list: [
    //     { value: 'First.Name', title: 'First Name' },
    //     { value: 'Email', title: 'Email' },
    //     ],
    //     ai_request: (request, respondWith) => respondWith.string(() => Promise.reject('See docs to implement AI Assistant')),
    // });
});
