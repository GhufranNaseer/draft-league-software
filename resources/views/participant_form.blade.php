<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Participant Registration</title>
    @include('partials.head-favicon')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/cropper.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/participant-form.css') }}?v={{ file_exists(public_path('assets/css/participant-form.css')) ? filemtime(public_path('assets/css/participant-form.css')) : '2' }}">
    <link rel="stylesheet" href="{{ asset('assets/css/navbar.css') }}">
    <style>
        .field-pair {
            display: grid;
            grid-template-columns: 1fr 0fr;
            column-gap: 0;
            transition: grid-template-columns 0.3s ease, column-gap 0.3s ease;
            margin-bottom: 1rem;
        }
        .field-pair.open {
            grid-template-columns: 1fr 1fr;
            column-gap: 16px;
        }
        .field-pair .field-col {
            min-width: 0;
        }
        .field-pair .second-field {
            min-width: 0;
            overflow: hidden;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.25s ease, visibility 0.25s ease;
        }
        .field-pair.open .second-field {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
        }
        .registration-countdown {
            position: fixed;
            right: 18px;
            bottom: 18px;
            z-index: 1040;
            width: min(360px, calc(100vw - 24px));
            margin: 0;
            padding: 14px 16px;
            border-radius: 12px;
            background: linear-gradient(135deg, #007342 0%, #9FC210 100%);
            color: #fff;
            text-align: center;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.28);
        }
        .registration-countdown .countdown-label {
            font-size: 0.95rem;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            opacity: 0.9;
        }
        .countdown-clock {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 10px;
        }
        .countdown-clock span {
            display: inline-flex;
            flex-direction: column;
            min-width: 64px;
            padding: 8px 6px;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.16);
            font-size: 1.4rem;
            font-weight: 700;
            line-height: 1;
        }
        .countdown-clock small {
            margin-top: 6px;
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .countdown-deadline {
            margin-top: 8px;
            font-size: 0.78rem;
            opacity: 0.92;
        }
        @media (max-width: 767.98px) {
            body:has(#registrationCountdown) {
                padding-bottom: 168px;
            }
            .registration-countdown {
                left: 10px;
                right: 10px;
                bottom: 10px;
                width: auto;
                padding: 10px 12px;
            }
            .registration-countdown .countdown-label {
                font-size: 0.78rem;
            }
            .countdown-clock {
                gap: 8px;
                margin-top: 8px;
            }
            .countdown-clock span {
                min-width: 58px;
                padding: 6px 4px;
                font-size: 1.15rem;
            }
            .countdown-deadline {
                margin-top: 6px;
                font-size: 0.72rem;
            }
        }
        @media (max-width: 767.98px) {
            .field-pair {
                display: block;
                margin-bottom: 1rem;
            }
            .field-pair .second-field {
                display: none;
                margin-top: 1rem;
                opacity: 0;
                visibility: hidden;
            }
            .field-pair.open .second-field {
                display: block;
                opacity: 1;
                visibility: visible;
                pointer-events: auto;
            }
        }
    </style>
</head>

<body>
    <div class="container" style="max-width:900px; margin-top:24px;">
        <div class="form-container">
            <div class="form-header">
                <img src="{{ asset('images/registration-header.jpeg') }}?v={{ file_exists(public_path('images/registration-header.jpeg')) ? filemtime(public_path('images/registration-header.jpeg')) : '1' }}" alt="PTPL Player Registration Banner" class="form-logo" style="max-width: 872px; width: 100%; height: auto; border-radius: 8px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);">
                <h2>Player Registration</h2>
            </div>
            <div class="form-body">
                <div class="alert alert-danger alert-error" id="errorAlert"></div>

                @unless($formSetting->isRegistrationClosed())
                <form id="registrationForm" method="POST" action="{{ route('form.submit') }}"
                    enctype="multipart/form-data">
                    @csrf
                    <div class="row">

                        <div class="col-md-12 mb-3">
                            <label class="form-label required" for="league_type">LEAGUE</label>
                            <select class="form-select" id="league_type" name="league_type" required>
                                <option value="">Select League</option>
                                @foreach(($leagues ?? collect()) as $league)
                                    <option value="{{ $league->slug }}">{{ $league->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label required" for="first_name">FIRST NAME</label>
                            <input class="form-control" id="first_name" name="first_name" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label required" for="last_name">LAST NAME</label>
                            <input class="form-control" id="last_name" name="last_name" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label required" for="nick_name"
                                title="Nick Name or Alias is a pseudo name of a person used instead of their real name">NICK
                                NAME/ALIAS</label>
                            <input class="form-control" id="nick_name" name="nick_name"
                                title="Nick Name or Alias is a pseudo name of a person used instead of their real name"
                                required>
                        </div>
                    </div>


                    <div class="field-pair" id="categoryPair">
                        <div class="field-col">
                            <label class="form-label required" for="player_category">PLAYER CATEGORY</label>
                            <select class="form-select" id="player_category" name="player_category" required>
                                <option value="">Select Category</option>
                                <option value="Batsman">Batsman</option>
                                <option value="Bowler">Bowler</option>
                                <option value="All-Rounder">All-Rounder</option>
                                <option value="Wicketkeeper">Wicketkeeper</option>
                            </select>
                        </div>
                        <div class="field-col second-field" id="playerStyleCol">
                            <label class="form-label required" for="player_style">PLAYER STYLE</label>
                            <select class="form-select" id="player_style" name="player_style" disabled>
                                <option value="">Select Style</option>
                            </select>
                        </div>
                    </div>

                    <div class="field-pair" id="editionPair">
                        <div class="field-col">
                            <label class="form-label required" for="previous_edition">PREVIOUS EDITION</label>
                            <select class="form-select" id="previous_edition" name="previous_edition" required>
                                <option value="">Select Previous Edition</option>
                                <option value="None">None (Fresh / Never Participated)</option>
                                <option value="KTPL Season 1">KTPL Season 1</option>
                                <option value="KTPL Season 2">KTPL Season 2</option>
                                <option value="KTPL Season 3">KTPL Season 3</option>
                                <option value="KTPL Season 4">KTPL Season 4</option>
                                <option value="PTPL Season 1">PTPL Season 1</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="field-col second-field" id="otherEditionCol">
                            <label class="form-label required" for="other_edition_details">SPECIFY OTHER EDITION</label>
                            <input class="form-control" id="other_edition_details" name="other_edition_details" placeholder="Enter tournament or edition name" disabled>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="performance"
                            title="Enter your cricket performance details, achievements, match statistics, or any awards received.">PERFORMANCE DETAILS / ACHIEVEMENTS (OPTIONAL)</label>
                        <textarea class="form-control" id="performance" name="performance"
                            style="field-sizing: content;"
                            placeholder="Enter stats, past tournament participation, awards, or achievements..."></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="city">CITY</label>
                            <input class="form-control" id="city" name="city" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="address">ADDRESS</label>
                            <input class="form-control" id="address" name="address" required>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="mobile">MOBILE</label>
                            <input type="tel" class="form-control" id="mobile" name="mobile" required placeholder="+92 XXX XXXXXXX" maxlength="15" autocomplete="tel">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="email">EMAIL</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="emergency_contact">Emergency Contact</label>
                            <input type="tel" class="form-control" id="emergency_contact" name="emergency_contact" required
                                placeholder="+92 XXX XXXXXXX" maxlength="15" autocomplete="tel">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="shirt_number">SHIRT NUMBER</label>
                            <input class="form-control" id="shirt_number" name="shirt_number" required>
                        </div>
                        <!-- <div class="col-md-6 mb-3">
                            <label class="form-label required" for="medical_info">Medical Information</label>
                            <textarea class="form-control" id="medical_info" name="medical_info"
                                style="field-sizing: content;" required></textarea>
                        </div> -->
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="dob">DOB</label>
                            <input type="date" class="form-control" id="dob" name="dob" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="kit_size">KIT SIZE</label>
                            <select class="form-select" id="kit_size" name="kit_size" required>
                                <option value="">Select</option>
                                <option value="small">small</option>
                                <option value="medium">medium</option>
                                <option value="large">large</option>
                                <option value="xl">XL</option>
                                <option value="xxl">XXL</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="nationality">NATIONALITY</label>
                            <select class="form-select" id="nationality" name="nationality" required style="pointer-events: none; background-color: #e9ecef;" tabindex="-1" aria-readonly="true">
                                <option value="">Select Nationality</option>
                                @php
                                $nationalities =
                                ['Afghanistan','Albania','Algeria','Andorra','Angola','Argentina','Armenia','Australia','Austria','Azerbaijan','Bahamas','Bahrain','Bangladesh','Barbados','Belarus','Belgium','Belize','Benin','Bhutan','Bolivia','Bosnia
                                and Herzegovina','Botswana','Brazil','Brunei','Bulgaria','Burkina
                                Faso','Burundi','Cambodia','Cameroon','Canada','Cape Verde','Central African
                                Republic','Chad','Chile','China','Colombia','Comoros','Congo','Costa
                                Rica','Croatia','Cuba','Cyprus','Czech
                                Republic','Denmark','Djibouti','Dominica','Dominican Republic','Ecuador','Egypt','El
                                Salvador','Equatorial
                                Guinea','Eritrea','Estonia','Ethiopia','Fiji','Finland','France','Gabon','Gambia','Georgia','Germany','Ghana','Greece','Grenada','Guatemala','Guinea','Guinea-Bissau','Guyana','Haiti','Honduras','Hungary','Iceland','Indonesia','Iran','Iraq','Ireland','Italy','Jamaica','Japan','Jordan','Kazakhstan','Kenya','Kuwait','Kyrgyzstan','Laos','Latvia','Lebanon','Lesotho','Liberia','Libya','Liechtenstein','Lithuania','Luxembourg','Madagascar','Malawi','Malaysia','Maldives','Mali','Malta','Mauritania','Mauritius','Mexico','Moldova','Monaco','Mongolia','Montenegro','Morocco','Mozambique','Myanmar','Namibia','Nepal','Netherlands','New
                                Zealand','Nicaragua','Niger','Nigeria','Norway','Oman','Pakistan','Palestine','Panama','Papua
                                New
                                Guinea','Paraguay','Peru','Philippines','Poland','Portugal','Qatar','Romania','Russia','Rwanda','Saudi
                                Arabia','Senegal','Serbia','Singapore','Slovakia','Slovenia','Somalia','South
                                Africa','South Korea','Spain','Sri
                                Lanka','Sudan','Suriname','Sweden','Switzerland','Syria','Taiwan','Tajikistan','Tanzania','Thailand','Togo','Trinidad
                                and Tobago','Tunisia','Turkey','Turkmenistan','Uganda','Ukraine','United Arab
                                Emirates','United Kingdom','United
                                States','Uruguay','Uzbekistan','Venezuela','Vietnam','Yemen','Zambia','Zimbabwe'];
                                $nationalities = array_filter($nationalities, function($n){ return $n !== 'India' && $n
                                !== 'Israel'; });
                                sort($nationalities);
                                @endphp
                                @foreach($nationalities as $nation)
                                <option value="{{ $nation }}" {{ $nation === 'Pakistan' ? 'selected' : '' }}>{{ $nation }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted" style="font-size: 11px;">Fixed to Pakistan for this edition.</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label required" for="identity" id="identityLabel">CNIC (XXXXX-XXXXXXX-X)</label>
                            <input class="form-control" id="identity" name="identity" placeholder="XXXXX-XXXXXXX-X" maxlength="15"
                                required>
                        </div>
                    </div>

                    <div class="row">

                        <div class="mb-3">
                            <label class="form-label required"
                                title="Passport-size formal photograph with plain white background, neutral expression, direct eye contact, even lighting, and professional attire suitable for official records.">PICTURE
                                (passport size)</label>
                            <div class="row">
                                <div class="col-md-9 mb-3"
                                    style="display: flex;justify-content: center;align-items: center;">
                                    <div class="file-upload-area" id="photoArea" style="flex-grow:4;">
                                        <div class="file-upload-icon"><i class="bi bi-cloud-upload"></i></div>
                                        <p
                                            title="Passport-size formal photograph with plain white background, neutral expression, direct eye contact, even lighting, and professional attire suitable for official records.">
                                            Drag & drop or click to select</p>
                                        <input type="file" id="passport_picture" name="passport_picture" accept="image/*"
                                            style="display:none;" required>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <img src="{{asset('assets/images/reference.webp')}}" alt="Passport Size" class="mb-2"
                                        style="border-radius:8px; width:150px;"
                                        title="Passport-size formal photograph with plain white background, neutral expression, direct eye contact, even lighting, and professional attire suitable for official records.">
                                    <small>Example of acceptable photo</small>
                                </div>
                            </div>
                            <div class="file-preview" id="photoPreview">Selected: <span id="photoName"></span></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label required"
                                id="id_picture_document"
                                title="ID card or national identity card photograph with plain white background, neutral expression, direct eye contact, even lighting, and professional attire suitable for official records.">PICTURE
                                (CNIC/IDENTITY)</label>
                            <div class="row">
                                <div class="col-md-9 mb-3"
                                    style="display: flex;justify-content: center;align-items: center;">
                                    <div class="file-upload-area" id="photoArea_id" style="flex-grow:4;">
                                        <div class="file-upload-icon"><i class="bi bi-cloud-upload"></i></div>
                                        <p
                                            title="ID card or national identity card photograph with plain white background, neutral expression, direct eye contact, even lighting, and professional attire suitable for official records.">
                                            Drag & drop or click to select</p>
                                        <input type="file" id="id_picture" name="id_picture" accept="image/*"
                                            style="display:none;" required>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <img src="{{asset('assets/images/cnic_front.webp')}}" alt="ID Card" class="mb-2"
                                        style="border-radius:8px; width:150px;"
                                        title="ID card or national identity card photograph with plain white background, neutral expression, direct eye contact, even lighting, and professional attire suitable for official records.">
                                    <small>Example of acceptable photo</small>
                                </div>
                            </div>
                            <div class="file-preview" id="photoPreview_id">Selected: <span id="photoName_id"></span></div>
                        </div>
                    </div>

                    <div id="travelBlock"
                        style="display:none; border:1px solid #dee2e6; padding:16px; border-radius:8px; margin-bottom:16px; box-shadow: 3px 3px 15px 3px #888888;">
                        <h4>Travel Information</h4>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="airline">AIRLINE</label>
                                <input class="form-control" id="airline" name="airline">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label" for="arrival_date">ARRIVAL DATE</label>
                                <input type="date" class="form-control" id="arrival_date" name="arrival_date">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label" for="arrival_time">ARRIVAL TIME</label>
                                <input type="time" class="form-control" id="arrival_time" name="arrival_time">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="hotel_name">HOTEL NAME</label>
                                <input class="form-control" id="hotel_name" name="hotel_name">
                            </div>
                            {{-- <div class="col-md-6 mb-3">
                                <label class="form-label">HOTEL RESERVATION (PDF)</label>
                                <div class="file-upload-area" id="hotelArea">
                                    <div class="file-upload-icon"><i class="bi bi-file-earmark-pdf"></i></div>
                                    <p>Upload hotel reservation (PDF)</p>
                                    <input type="file" id="hotel_reservation" name="hotel_reservation"
                                        accept="application/pdf" style="display:none;">
                                </div>
                                <div class="file-preview" id="hotelPreview">Selected: <span id="hotelName"></span></div>

                                <label class="form-label mt-3">FLIGHT RESERVATION (PDF)</label>
                                <div class="file-upload-area" id="flightArea">
                                    <div class="file-upload-icon"><i class="bi bi-file-earmark-pdf"></i></div>
                                    <p>Upload flight reservation (PDF)</p>
                                    <input type="file" id="flight_reservation" name="flight_reservation"
                                        accept="application/pdf" style="display:none;">
                                </div>
                                <div class="file-preview" id="flightPreview">Selected: <span id="flightName"></span>
                                </div>
                            </div> --}}
                            <div class="col-md-3 mb-3">
                                <label class="form-label" for="checkin">CHECKIN</label>
                                <input type="date" class="form-control" id="checkin" name="checkin">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label" for="checkout">CHECKOUT</label>
                                <input type="date" class="form-control" id="checkout" name="checkout">
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-submit">Submit Registration</button>
                </form>
                @endunless

                <div class="alert alert-success mt-4" id="successMessage" style="display:none;">
                    <div class="success-icon"><i class="bi bi-check-circle"></i></div>
                    <h4>Registration Successful</h4>
                    <p>Thank you. A confirmation email will be sent to you.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="spinner-container" id="spinner">
        <div class="spinner"></div>
    </div>

    <!-- Crop Modal for Passport Picture (Exact 7:9 Aspect Ratio) -->
    <div class="modal fade" id="cropModal" tabindex="-1" aria-labelledby="cropModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="cropModalLabel"><i class="bi bi-crop"></i> Crop Passport Photo (7:9 Ratio)</h5>
                    <button type="button" class="btn-close" id="btnCancelCropX" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-info-circle"></i> Please crop the photo to the required passport dimensions (7:9 ratio). Drag and adjust the box, then click "Crop & Save".
                    </div>
                    <div class="row">
                        <div class="col-md-8">
                            <div style="max-height: 400px; background-color: #f8f9fa; display: flex; align-items: center; justify-content: center; overflow: hidden; border-radius: 6px;">
                                <img id="cropImage" src="" alt="Photo to crop" style="max-width: 100%; display: block;">
                            </div>
                            <div class="d-flex gap-2 justify-content-center mt-3">
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnZoomIn" title="Zoom In"><i class="bi bi-zoom-in"></i></button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnZoomOut" title="Zoom Out"><i class="bi bi-zoom-out"></i></button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRotateLeft" title="Rotate Left"><i class="bi bi-arrow-counterclockwise"></i></button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnRotateRight" title="Rotate Right"><i class="bi bi-arrow-clockwise"></i></button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnResetCrop" title="Reset"><i class="bi bi-arrow-repeat"></i> Reset</button>
                            </div>
                        </div>
                        <div class="col-md-4 text-center">
                            <h6 class="text-muted mb-2">Live Preview (7:9)</h6>
                            <div style="width: 140px; height: 180px; margin: 0 auto; overflow: hidden; border: 2px dashed #0d6efd; border-radius: 8px; background-color: #f1f3f5;" id="cropResultPreview">
                            </div>
                            <small class="text-muted d-block mt-2">Required Passport Format</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" id="btnCancelCrop" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="btnApplyCrop"><i class="bi bi-check-lg"></i> Crop & Save</button>
                </div>
            </div>
        </div>
    </div>

    @if($formSetting->showsCountdown())
        <div id="registrationCountdown" class="registration-countdown" aria-live="polite" data-remaining-seconds="{{ $formSetting->remainingSeconds() }}">
            <div class="countdown-label">Registration closes in</div>
            <div class="countdown-clock">
                <span><b data-unit="days">00</b><small>Days</small></span>
                <span><b data-unit="hours">00</b><small>Hours</small></span>
                <span><b data-unit="minutes">00</b><small>Minutes</small></span>
                <span><b data-unit="seconds">00</b><small>Seconds</small></span>
            </div>
            <div class="countdown-deadline">Closes {{ $formSetting->expires_at?->timezone('Asia/Karachi')->format('d M Y, h:i A') }} PKT</div>
        </div>
    @endif

    @if($formSetting->is_active)
        <div
            id="registrationGate"
            data-active="1"
            data-closed="{{ $formSetting->isRegistrationClosed() ? '1' : '0' }}"
            data-expires-at="{{ $formSetting->expires_at?->toIso8601String() }}"
        ></div>
        <div class="modal fade" id="registrationClosedModal" tabindex="-1" aria-labelledby="registrationClosedTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header" style="background: linear-gradient(135deg, #007342 0%, #9FC210 100%); color: #fff;">
                        <h5 class="modal-title" id="registrationClosedTitle">{{ $formSetting->message_title }}</h5>
                    </div>
                    <div class="modal-body">
                        <p class="mb-0" style="white-space: pre-line;">{{ $formSetting->message_description }}</p>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ asset('assets/js/cropper.min.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const gate = document.getElementById('registrationGate');

            function closeRegistration() {
                const countdown = document.getElementById('registrationCountdown');
                const form = document.getElementById('registrationForm');
                if (countdown) {
                    countdown.remove();
                }
                if (form) {
                    form.remove();
                }
                const modalEl = document.getElementById('registrationClosedModal');
                if (modalEl && window.bootstrap) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl, {
                        backdrop: 'static',
                        keyboard: false
                    }).show();
                }
            }

            if (gate && gate.dataset.closed === '1') {
                closeRegistration();
                return;
            }

            const countdown = document.getElementById('registrationCountdown');
            if (countdown) {
                let remaining = parseInt(countdown.dataset.remainingSeconds || '0', 10);
                const units = {
                    days: countdown.querySelector('[data-unit="days"]'),
                    hours: countdown.querySelector('[data-unit="hours"]'),
                    minutes: countdown.querySelector('[data-unit="minutes"]'),
                    seconds: countdown.querySelector('[data-unit="seconds"]')
                };
                const pad = (value) => String(value).padStart(2, '0');
                const render = () => {
                    const totalSeconds = Math.max(0, remaining);
                    if (units.days) units.days.textContent = pad(Math.floor(totalSeconds / 86400));
                    if (units.hours) units.hours.textContent = pad(Math.floor((totalSeconds % 86400) / 3600));
                    if (units.minutes) units.minutes.textContent = pad(Math.floor((totalSeconds % 3600) / 60));
                    if (units.seconds) units.seconds.textContent = pad(totalSeconds % 60);
                };
                const tick = () => {
                    if (remaining <= 0) {
                        closeRegistration();
                        return;
                    }
                    render();
                    remaining -= 1;
                    window.setTimeout(tick, 1000);
                };
                tick();
            }

            if (!document.getElementById('registrationForm')) {
                return;
            }

            // Crop mechanism for Passport Photo (Exact 7:9 Aspect Ratio)
            const photoArea = document.getElementById('photoArea');
            const photoInput = document.getElementById('passport_picture');
            const photoPreview = document.getElementById('photoPreview');
            const photoName = document.getElementById('photoName');
            const cropModalEl = document.getElementById('cropModal');
            const cropModal = new bootstrap.Modal(cropModalEl);
            const cropImage = document.getElementById('cropImage');
            const btnApplyCrop = document.getElementById('btnApplyCrop');
            const btnCancelCrop = document.getElementById('btnCancelCrop');
            const btnCancelCropX = document.getElementById('btnCancelCropX');
            let cropper = null;
            let originalFilename = '';
            let croppedFileObject = null;

            photoArea.addEventListener('click', (e) => {
                if (e.target !== photoInput) {
                    photoInput.click();
                }
            });
            photoInput.addEventListener('click', (e) => e.stopPropagation());
            photoArea.addEventListener('dragover', e => {
                e.preventDefault();
                photoArea.classList.add('dragover');
            });
            photoArea.addEventListener('dragleave', () => photoArea.classList.remove('dragover'));
            photoArea.addEventListener('drop', e => {
                e.preventDefault();
                photoArea.classList.remove('dragover');
                if (e.dataTransfer.files && e.dataTransfer.files.length) {
                    handlePhotoFile(e.dataTransfer.files[0]);
                }
            });

            photoInput.addEventListener('change', () => {
                if (photoInput.files && photoInput.files.length) {
                    if (photoInput.files[0] !== croppedFileObject) {
                        handlePhotoFile(photoInput.files[0]);
                    }
                }
            });

            function handlePhotoFile(file) {
                if (!file || !file.type.startsWith('image/')) {
                    alert('Please select a valid image file (JPEG, PNG).');
                    return;
                }
                originalFilename = file.name;
                const reader = new FileReader();
                reader.onload = (e) => {
                    cropImage.src = e.target.result;
                    cropModal.show();
                };
                reader.readAsDataURL(file);
            }

            cropModalEl.addEventListener('shown.bs.modal', function () {
                if (cropper) {
                    cropper.destroy();
                }
                cropper = new Cropper(cropImage, {
                    aspectRatio: 7 / 9,
                    viewMode: 1,
                    autoCropArea: 0.9,
                    responsive: true,
                    preview: '#cropResultPreview'
                });
            });

            cropModalEl.addEventListener('hidden.bs.modal', function () {
                if (cropper) {
                    cropper.destroy();
                    cropper = null;
                }
                if (!croppedFileObject && (!photoInput.files || photoInput.files.length === 0)) {
                    photoInput.value = '';
                    photoPreview.classList.remove('show');
                }
            });

            document.getElementById('btnZoomIn').addEventListener('click', () => cropper && cropper.zoom(0.1));
            document.getElementById('btnZoomOut').addEventListener('click', () => cropper && cropper.zoom(-0.1));
            document.getElementById('btnRotateLeft').addEventListener('click', () => cropper && cropper.rotate(-90));
            document.getElementById('btnRotateRight').addEventListener('click', () => cropper && cropper.rotate(90));
            document.getElementById('btnResetCrop').addEventListener('click', () => cropper && cropper.reset());

            function cancelCrop() {
                cropModal.hide();
                if (!croppedFileObject) {
                    photoInput.value = '';
                    photoPreview.classList.remove('show');
                }
            }
            btnCancelCrop.addEventListener('click', cancelCrop);
            btnCancelCropX.addEventListener('click', cancelCrop);

            btnApplyCrop.addEventListener('click', function () {
                if (!cropper) return;
                const canvas = cropper.getCroppedCanvas({
                    width: 700,
                    height: 900,
                    imageSmoothingEnabled: true,
                    imageSmoothingQuality: 'high'
                });

                canvas.toBlob(function (blob) {
                    if (!blob) {
                        alert('Could not crop the image. Please try again.');
                        return;
                    }
                    const nameParts = originalFilename.split('.');
                    if (nameParts.length > 1) {
                        nameParts.pop();
                    }
                    const newName = nameParts.join('.') + '_cropped_7x9.jpg';

                    croppedFileObject = new File([blob], newName, { type: 'image/jpeg' });
                    const dt = new DataTransfer();
                    dt.items.add(croppedFileObject);
                    photoInput.files = dt.files;

                    photoPreview.classList.add('show');
                    photoName.innerHTML = '<strong>' + newName + '</strong> <span class="badge bg-success ms-2">Cropped (7:9)</span>';

                    cropModal.hide();
                }, 'image/jpeg', 0.92);
            });

            const photoAreaId = document.getElementById('photoArea_id');
            const idInput = document.getElementById('id_picture');
            const idPreview = document.getElementById('photoPreview_id');
            const idName = document.getElementById('photoName_id');
            photoAreaId.addEventListener('click', () => idInput.click());
            photoAreaId.addEventListener('dragover', e => {
                e.preventDefault();
                photoAreaId.classList.add('dragover');
            });
            photoAreaId.addEventListener('dragleave', () => photoAreaId.classList.remove('dragover'));
            photoAreaId.addEventListener('drop', e => {
                e.preventDefault();
                photoAreaId.classList.remove('dragover');
                idInput.files = e.dataTransfer.files;
                updateId();
            });
            idInput.addEventListener('change', updateId);

            function updateId() {
                if (idInput.files.length) {
                    idPreview.classList.add('show');
                    idName.textContent = idInput.files[0].name
                } else {
                    idPreview.classList.remove('show')
                }
            }

            // Hotel reservation upload
            // const hotelArea = document.getElementById('hotelArea');
            // const hotelInput = document.getElementById('hotel_reservation');
            // const hotelPreview = document.getElementById('hotelPreview');
            // const hotelName = document.getElementById('hotelName');
            // hotelArea.addEventListener('click', () => hotelInput.click());
            // hotelArea.addEventListener('dragover', e=>{ e.preventDefault(); hotelArea.classList.add('dragover'); });
            // hotelArea.addEventListener('dragleave', ()=> hotelArea.classList.remove('dragover'));
            // hotelArea.addEventListener('drop', e=>{ e.preventDefault(); hotelArea.classList.remove('dragover'); hotelInput.files = e.dataTransfer.files; updateHotel(); });
            // hotelInput.addEventListener('change', updateHotel);
            // function updateHotel(){ if(hotelInput.files.length){ hotelPreview.classList.add('show'); hotelName.textContent = hotelInput.files[0].name } else { hotelPreview.classList.remove('show') } }

            // Flight reservation upload
            // const flightArea = document.getElementById('flightArea');
            // const flightInput = document.getElementById('flight_reservation');
            // const flightPreview = document.getElementById('flightPreview');
            // const flightName = document.getElementById('flightName');
            // flightArea.addEventListener('click', () => flightInput.click());
            // flightArea.addEventListener('dragover', e=>{ e.preventDefault(); flightArea.classList.add('dragover'); });
            // flightArea.addEventListener('dragleave', ()=> flightArea.classList.remove('dragover'));
            // flightArea.addEventListener('drop', e=>{ e.preventDefault(); flightArea.classList.remove('dragover'); flightInput.files = e.dataTransfer.files; updateFlight(); });
            // flightInput.addEventListener('change', updateFlight);
            // function updateFlight(){ if(flightInput.files.length){ flightPreview.classList.add('show'); flightName.textContent = flightInput.files[0].name } else { flightPreview.classList.remove('show') } }

            // toggle travel-related fields based on nationality
            const nationalitySelect = document.getElementById('nationality');
            const travelBlock = document.getElementById('travelBlock');
            const identityLabel = document.getElementById('identityLabel');
            const identityPicture = document.getElementById('id_picture_document');

            function toggleRelevantFields() {
                const val = nationalitySelect.value || '';
                const show = val !== '' && val !== 'Pakistan';
                travelBlock.style.display = show ? '' : 'none';
                identityLabel.textContent = show ? 'Passport Number' : 'CNIC (XXXXX-XXXXXXX-X)';
                identityPicture.textContent = show ? 'Passport Picture' : 'CNIC/ID CARD';
                // enable/disable contained controls to avoid browser validation on hidden fields
                const controls = travelBlock.querySelectorAll('input, select, textarea');
                controls.forEach(c => {
                    c.disabled = !show;
                });
            }
            nationalitySelect.addEventListener('change', toggleRelevantFields);
            toggleRelevantFields();

            // Player Category & Style Dynamic Dropdown
            const categoryStyles = {
                'Batsman': [
                    'Right-Handed Batsman',
                    'Left-Handed Batsman'
                ],
                'Bowler': [
                    'Right-Arm Fast',
                    'Left-Arm Fast',
                    'Right-Arm Leg Spin',
                    'Left-Arm Spinner',
                    'Off Spinner'
                ],
                'All-Rounder': [
                    'Right-Hand Batsman / Fast Bowler',
                    'Right-Hand Batsman / Spin Bowler',
                    'Left-Hand Batsman / Fast Bowler',
                    'Left-Hand Batsman / Spin Bowler',
                    'All Rounder'
                ],
                'Wicketkeeper': [
                    'Wicketkeeper Batsman (Right-Hand)',
                    'Wicketkeeper Batsman (Left-Hand)',
                    'Wicketkeeper'
                ]
            };

            const categoryPair = document.getElementById('categoryPair');
            const playerCategorySelect = document.getElementById('player_category');
            const playerStyleSelect = document.getElementById('player_style');

            playerCategorySelect.addEventListener('change', function() {
                const category = this.value;
                playerStyleSelect.innerHTML = '<option value="">Select Style</option>';
                if (category && categoryStyles[category]) {
                    categoryStyles[category].forEach(style => {
                        const opt = document.createElement('option');
                        opt.value = style;
                        opt.textContent = style;
                        playerStyleSelect.appendChild(opt);
                    });
                    categoryPair.classList.add('open');
                    playerStyleSelect.disabled = false;
                    playerStyleSelect.required = true;
                } else {
                    categoryPair.classList.remove('open');
                    playerStyleSelect.disabled = true;
                    playerStyleSelect.required = false;
                    playerStyleSelect.value = '';
                }
            });

            // Previous Edition & Other field toggle
            const editionPair = document.getElementById('editionPair');
            const previousEditionSelect = document.getElementById('previous_edition');
            const otherEditionInput = document.getElementById('other_edition_details');

            previousEditionSelect.addEventListener('change', function() {
                if (this.value === 'Other') {
                    editionPair.classList.add('open');
                    otherEditionInput.disabled = false;
                    otherEditionInput.required = true;
                } else {
                    editionPair.classList.remove('open');
                    otherEditionInput.disabled = true;
                    otherEditionInput.required = false;
                    otherEditionInput.value = '';
                }
            });

            // Restrict non-numeric inputs and format Phone (+92 XXX XXXXXXX)
            function attachPhoneMask(input) {
                input.addEventListener('keydown', function(e) {
                    if (['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(e.key) ||
                        (e.ctrlKey || e.metaKey)) {
                        return;
                    }
                    if (!/^[0-9]$/.test(e.key)) {
                        e.preventDefault();
                    }
                });

                input.addEventListener('input', function() {
                    let digits = this.value.replace(/\D/g, '');
                    if (digits.startsWith('92')) {
                        digits = digits.substring(2);
                    } else if (digits.startsWith('0')) {
                        digits = digits.substring(1);
                    }
                    if (digits.length > 10) {
                        digits = digits.substring(0, 10);
                    }
                    if (digits.length === 0) {
                        this.value = '';
                        return;
                    }
                    let formatted = '+92 ';
                    if (digits.length <= 3) {
                        formatted += digits;
                    } else {
                        formatted += digits.substring(0, 3) + ' ' + digits.substring(3);
                    }
                    this.value = formatted;
                });

                input.addEventListener('blur', function() {
                    if (this.value === '+92 ' || this.value === '+92') {
                        this.value = '';
                    }
                });
            }

            const mobileInput = document.getElementById('mobile');
            const emergencyInput = document.getElementById('emergency_contact');
            if (mobileInput) attachPhoneMask(mobileInput);
            if (emergencyInput) attachPhoneMask(emergencyInput);

            // Restrict non-numeric inputs and format CNIC (XXXXX-XXXXXXX-X)
            const cnicInput = document.getElementById('identity');
            if (cnicInput) {
                cnicInput.addEventListener('keydown', function(e) {
                    if (['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(e.key) ||
                        (e.ctrlKey || e.metaKey)) {
                        return;
                    }
                    if (!/^[0-9]$/.test(e.key)) {
                        e.preventDefault();
                    }
                });

                cnicInput.addEventListener('input', function() {
                    let digits = this.value.replace(/\D/g, '');
                    if (digits.length > 13) {
                        digits = digits.substring(0, 13);
                    }
                    if (digits.length === 0) {
                        this.value = '';
                        return;
                    }
                    let formatted = '';
                    if (digits.length <= 5) {
                        formatted = digits;
                    } else if (digits.length <= 12) {
                        formatted = digits.substring(0, 5) + '-' + digits.substring(5);
                    } else {
                        formatted = digits.substring(0, 5) + '-' + digits.substring(5, 12) + '-' + digits.substring(12);
                    }
                    this.value = formatted;
                });
            }

            // Form submit
            document.getElementById('registrationForm').addEventListener('submit', function(e) {
                e.preventDefault();

                if (!playerCategorySelect.value) {
                    showError('Please select a player category.');
                    return;
                }
                if (!playerStyleSelect.disabled && !playerStyleSelect.value) {
                    showError('Please select a player style.');
                    return;
                }

                // Check CNIC length/format
                const cnicVal = cnicInput ? cnicInput.value.trim() : '';
                if (!/^\d{5}-\d{7}-\d{1}$/.test(cnicVal)) {
                    showError('Please enter a valid 13-digit CNIC in the format XXXXX-XXXXXXX-X');
                    return;
                }

                // Check Mobile format
                const mobileVal = mobileInput ? mobileInput.value.trim() : '';
                if (!/^\+92\s?3\d{2}\s?\d{7}$/.test(mobileVal)) {
                    showError('Please enter a valid Pakistani mobile number in the format +92 XXX XXXXXXX');
                    return;
                }

                const spinner = document.getElementById('spinner');
                spinner.classList.add('show');
                const fd = new FormData(this);

                // Ensure skill_categories[] array contains both category and style
                fd.append('skill_categories[]', playerCategorySelect.value);
                if (!playerStyleSelect.disabled && playerStyleSelect.value) {
                    fd.append('skill_categories[]', playerStyleSelect.value);
                }

                fetch('{{ route("form.submit") }}', {
                        method: 'POST',
                        body: fd,
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                            'Accept': 'application/json'
                        }
                    })
                    .then(r => r.json().catch(() => ({
                        success: false,
                        message: 'Invalid server response'
                    }))).then(data => {
                        spinner.classList.remove('show');
                        if (data.registration_closed) {
                            closeRegistration();
                            return;
                        }
                        if (data.success) {
                            document.getElementById('registrationForm').style.display = 'none';
                            document.getElementById('successMessage').style.display = 'block';
                            setTimeout(() => location.reload(), 3000);
                        } else {
                            if (data.errors) {
                                let msg = '';
                                if (typeof data.errors === 'object') {
                                    msg = Object.values(data.errors).flat().join('<br>');
                                } else {
                                    msg = data.errors;
                                }
                                showError(msg);
                            } else {
                                showError(data.message || 'Submission failed');
                            }
                        }
                    }).catch(err => {
                        spinner.classList.remove('show');
                        showError(err.message || 'Network error');
                    });
            });

            function showError(msg) {
                const e = document.getElementById('errorAlert');
                e.innerHTML = msg;
                e.style.display = 'block';
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
            }
        });
    </script>
</body>

</html>