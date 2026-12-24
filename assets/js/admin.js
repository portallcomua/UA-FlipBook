jQuery(function($){
 $('.uafb-filter').on('input',function(){var q=$(this).val().toLowerCase();$('.uafb-file').each(function(){$(this).toggle($(this).data('path').indexOf(q)!==-1);});});
 $('.uafb-file input[type=checkbox]').on('change',function(){$(this).closest('.uafb-file').toggleClass('is-selected',this.checked);}).trigger('change');
});