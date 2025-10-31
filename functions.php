<?php
function fix_gmaps_api_key() {
	if(mb_strlen(acf_get_setting("google_api_key")) <= 0){
		acf_update_setting("google_api_key", "AIzaSyB_IPIgurN8IWyMVhjwNTDMHJI4AOikMaQ");
	}
}
add_action( 'admin_enqueue_scripts', 'fix_gmaps_api_key' );


$here = get_stylesheet_directory_uri();



function add_acf_fields_to_rest_api( $post_type ) {
	register_rest_field( $post_type,
		'acf',
		array(
			'get_callback'    => function( $object ) {
				return get_fields( $object['id'] );
			},
			'schema'          => null,
		)
	);
}
add_action( 'rest_api_init', function() {
	// Voeg hier de naam van uw custom post type toe, of 'post' voor standaard berichten
	add_acf_fields_to_rest_api( 'post' );
	// Bijvoorbeeld: add_acf_fields_to_rest_api( 'verhaal' );
});
