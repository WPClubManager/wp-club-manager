jQuery(document).ready(function($){
	var $latitude = $(".wpcm-latitude"),
		$longitude = $(".wpcm-longitude"),
		$address = $(".wpcm-address"),
		$typed = $(".wpcm-address-typed"),
		$picker = $(".wpcm-location-picker"),
		// 0,0 is what a failed lookup used to store, so it is not a pin.
		hasPin = !!(Number($latitude.val()) || Number($longitude.val()));

	// Tell the server when the user typed the address, as opposed to the picker filling it in.
	// Bound before the picker starts, so it still works if Google Maps fails to load.
	$address.on("input", function() {
		$typed.val("1");
	});

	// The Add New Venue form is submitted by AJAX and keeps its hidden inputs, so the
	// venue just added becomes the prefilled one for the next. Read what was submitted, not
	// the inputs: the pin may have been dragged for the next venue while this one was saving.
	$(document).on("ajaxSuccess", function(event, xhr, settings) {
		var data = new URLSearchParams(typeof settings.data === "string" ? settings.data : "");
		if (data.get("action") !== "add-tag" || !xhr.responseXML || $(xhr.responseXML).find("wp_error").length) {
			return;
		}
		$(".wpcm-rendered-latitude").val(data.get("term_meta[wpcm_latitude]"));
		$(".wpcm-rendered-longitude").val(data.get("term_meta[wpcm_longitude]"));
		$typed.val("");
	});

	$picker.locationpicker({
		location: {
			latitude: Number(hasPin ? $latitude.val() : $picker.data("default-latitude")),
			longitude: Number(hasPin ? $longitude.val() : $picker.data("default-longitude"))
		},
		// Zoomed out when there is no pin yet, so the user can find the venue.
		zoom: hasPin ? 15 : 5,
		radius: 0,
		// Without a pin, keep the venue's own address instead of looking up the default location's.
		// The picker then starts synchronously, so oninitialized undoes it before the user can act.
		locationName: $address.val(),
		enableReverseGeocode: hasPin,
		oninitialized: function($target) {
			if (!hasPin) {
				$latitude.val("");
				$longitude.val("");
				$target.data("locationpicker").settings.enableReverseGeocode = true;
			}
		},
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
