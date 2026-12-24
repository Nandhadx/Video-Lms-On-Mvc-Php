# face-api.js assets (self-hosted, version-pinned)

**Quick install:** from the project root run `php tools/install_face_api.php` (downloads a pinned build once, then everything is served locally).
The manual options below are only needed if that script cannot reach the internet.

Face verification loads **nothing from a CDN**. Use ONE matching pair of library + models. Mixing builds is the most common failure
(the two builds expect different model file names).

## Option A (recommended): @vladmandic/face-api 1.7.x  (maintained, bundles TensorFlow.js)
From the package's `dist/` and `model/` folders:

    public/assets/vendor/face-api/face-api.min.js        <- dist/face-api.js (or face-api.min.js)
    public/assets/vendor/face-api/models/
        ssd_mobilenetv1_model.json            ssd_mobilenetv1_model.bin
        face_landmark_68_model.json           face_landmark_68_model.bin
        face_recognition_model.json           face_recognition_model.bin

## Option B: original face-api.js 0.22.2 (needs tfjs 1.x loaded first as its own script)
Its `weights/` folder uses `*-weights_manifest.json` + `*-shard1/2` names. Do not combine these with Option A's library.

Then open  /assets/vendor/face-api/check.html  in the browser: it loads the library and each model and prints the exact error if something is wrong.
Serve over HTTPS (or localhost): browsers block camera access otherwise. Keep the same model set for all students: descriptors from
different models are not comparable.
