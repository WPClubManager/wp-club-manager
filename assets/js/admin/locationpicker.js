jQuery(document).ready(function($){
	var $latitude = $(".wpcm-latitude"),
		$longitude = $(".wpcm-longitude"),
		$address = $(".wpcm-address"),
		$typed = $(".wpcm-address-typed");

	// Tell the server when the user typed the address, as opposed to the picker filling it in.
	// Bound before the picker starts, so it still works if Google Maps fails to load.
	$address.on("input", function() {
		$typed.val("1");
	});

	// The Add New Venue form is submitted by AJAX and keeps its hidden inputs, so the
	// venue just added becomes the prefilled one for the next.
	$(document).on("ajaxSuccess", function(event, xhr, settings) {
		var data = typeof settings.data === "string" ? settings.data : "";
		if (!/(^|&)action=add-tag(&|$)/.test(data) || !xhr.responseXML || $(xhr.responseXML).find("wp_error").length) {
			return;
		}
		$(".wpcm-rendered-latitude").val($latitude.val());
		$(".wpcm-rendered-longitude").val($longitude.val());
		$typed.val("");
	});

	$(".wpcm-location-picker").locationpicker({
		location: {
			latitude: Number($latitude.val()),
			longitude: Number($longitude.val())
		},
		radius: 0,
		inputBinding: {
			latitudeInput: $latitude,
			longitudeInput: $longitude,
			locationNameInput: $address
		},
		addressFormat: null,
		enableAutocomplete: true,
		// Runs when the pin is dragged or a suggestion is chosen, not when the page loads.
		onchanged: function() {
			$typed.val("");
		}
	});
});
