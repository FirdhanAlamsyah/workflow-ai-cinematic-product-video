<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Cinematic Product Video Generator</title>
    <link rel="stylesheet" href="/styles.css" />
  </head>
  <body>
    <main class="app-shell">
      <header class="topbar">
        <div>
          <p class="eyebrow">Cinematic Product Video</p>
          <h1>Step-by-step product ad generator</h1>
          <p class="subcopy">Short brief, product photos, product sheet, then one Seedance clip at a time with visible reference slots.</p>
        </div>
        <div class="provider-card">
          <span>Providers</span>
          <strong id="providerStatus">Loading...</strong>
        </div>
      </header>

      <nav class="steps" aria-label="Workflow steps">
        <button class="step-tab is-active" data-step="setup">1 Brief</button>
        <button class="step-tab" data-step="sheet" hidden>2 Product Sheet</button>
        <button class="step-tab" data-step="clip1" hidden>3 Clip 1</button>
        <button class="step-tab" data-step="prepare2" hidden>4 Prepare Clip 2</button>
        <button class="step-tab" data-step="clip2" hidden>5 Clip 2</button>
        <button class="step-tab" data-step="prepare3" hidden>6 Prepare Clip 3</button>
        <button class="step-tab" data-step="clip3" hidden>7 Clip 3</button>
        <button class="step-tab" data-step="final" hidden>8 Final Merge</button>
      </nav>

      <section id="step-setup" class="stage is-active">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Input</p>
            <h2>Brief and product photos</h2>
            <p>Upload the product angles first. This step only creates the campaign plan and clip durations.</p>
          </div>
          <button id="generatePlan" type="button" class="primary">Generate Workflow</button>
        </div>

        <div class="form-grid">
          <label class="wide">
            Short Prompt
            <textarea id="brief" rows="4">buat video product eloi coco yang fresh wangi fun dan elegant</textarea>
          </label>
          <label>
            Seedance Model
            <input id="model" value="dreamina-seedance-2-0-260128" />
          </label>
          <label class="check">
            <input id="watermark" type="checkbox" />
            Watermark
          </label>
        </div>

        <div class="upload-panel">
          <div class="upload-head">
            <div>
              <strong>Product source photos</strong>
              <span>4-6 angles recommended. Local file, drag-drop, URL, or paste image.</span>
            </div>
            <div class="actions">
              <input id="fileInput" type="file" multiple accept="image/*,video/*,audio/*" hidden />
              <button id="pickFiles" type="button">Pick Files</button>
              <button id="addRef" type="button">Add URL</button>
            </div>
          </div>
          <div id="dropZone" class="drop-zone" tabindex="0">
            <strong>Drop product photos here</strong>
            <span>These are source inputs for product sheet generation, not final Seedance clip references.</span>
          </div>
          <div id="refs" class="source-list"></div>
        </div>

        <div class="settings-row">
          <div class="setting">
            <span>Aspect Ratio</span>
            <div class="segmented ratio-grid" id="ratioGroup">
              <button type="button" data-ratio="21:9">21:9</button>
              <button type="button" data-ratio="16:9">16:9</button>
              <button type="button" data-ratio="4:3">4:3</button>
              <button type="button" data-ratio="1:1">1:1</button>
              <button type="button" data-ratio="3:4">3:4</button>
              <button type="button" data-ratio="9:16" class="is-active">9:16</button>
              <button type="button" data-ratio-mode="smart">Smart</button>
            </div>
          </div>

          <div class="setting">
            <span>Resolution</span>
            <div class="segmented" id="resolutionGroup">
              <button type="button" data-resolution="480p">480p</button>
              <button type="button" data-resolution="720p" class="is-active">720p</button>
              <button type="button" data-resolution="1080p">1080p</button>
            </div>
          </div>

          <label>
            Total Duration
            <input id="totalDuration" type="number" min="1" max="45" value="30" />
          </label>

          <label>
            Output Sound
            <select id="outputSoundMode">
              <option value="off" selected>No sound, add music later</option>
              <option value="generate">Generate new Seedance audio</option>
              <option value="reference">Use previous clip audio reference</option>
            </select>
          </label>
        </div>

        <div class="output-block">
          <h3>Workflow Output</h3>
          <pre id="workflowOutput">Click Generate Workflow.</pre>
        </div>
      </section>

      <section id="step-sheet" class="stage">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Identity Lock</p>
            <h2>Generate product sheet</h2>
            <p>The generated sheet becomes <code>Image 1 / @Image1_ProductSheet</code> for every Seedance clip.</p>
          </div>
          <button id="generateSheet" type="button" class="primary">Generate Product Sheet</button>
        </div>
        <div class="split">
          <div>
            <h3>Product Sheet Prompt</h3>
            <pre id="productSheetPrompt">Generate workflow first.</pre>
          </div>
          <div>
            <h3>Generated Product Sheet</h3>
            <div id="sheetPreview" class="media-preview empty">No sheet generated yet.</div>
            <div id="sheetRefStack" class="ref-stack"></div>
          </div>
        </div>
      </section>

      <section id="step-clip1" class="stage">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Seedance Clip</p>
            <h2>Generate clip 1</h2>
            <p>Clip 1 only uses the product sheet as the main video reference.</p>
          </div>
          <div class="actions">
            <button id="previewClip1" type="button">Preview Endpoint Payload</button>
            <button id="submitClip1" type="button" class="primary">Generate Clip 1</button>
          </div>
        </div>
        <div class="split">
          <div>
            <h3>Clip 1 References</h3>
            <div id="clip1Refs" class="ref-stack"></div>
            <h3>Clip 1 Prompt</h3>
            <pre id="clip1Prompt">Generate workflow first.</pre>
          </div>
          <div>
            <h3>Clip 1 Result</h3>
            <label>
              Clip 1 Task ID
              <input id="clip1TaskId" placeholder="Returned by Seedance" />
            </label>
            <div class="actions">
              <button id="pollClip1" type="button">Poll Clip 1</button>
            </div>
            <label>
              Completed Clip 1 Video URL
              <input id="clip1VideoUrl" placeholder="Auto-filled by poll if provider response includes video URL" />
            </label>
            <pre id="clip1Output">No clip 1 task yet.</pre>
          </div>
        </div>
      </section>

      <section id="step-prepare2" class="stage">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Continuation Assets</p>
            <h2>Prepare clip 2 references</h2>
            <p>This downloads the completed clip 1 video and extracts explicit files for clip 2: last frame and audio.</p>
          </div>
          <button id="prepareContinuation" type="button" class="primary">Prepare Clip 2 Assets</button>
        </div>
        <div class="split">
          <div>
            <label>
              Clip 1 Video URL or Local Path
              <input id="continuationVideoUrl" placeholder="Paste video URL, data URL, or local file path" />
            </label>
            <label>
              Apply To
              <select id="continuationClipIndex"></select>
            </label>
            <pre id="prepareOutput">No continuation assets yet.</pre>
          </div>
          <div>
            <h3>Prepared Assets</h3>
            <div id="continuationPreview" class="media-preview empty">No extracted last frame/audio yet.</div>
          </div>
        </div>
      </section>

      <section id="step-clip2" class="stage">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Seedance Clip</p>
            <h2>Generate clip 2</h2>
            <p>Clip 2 has its own reference stack: product sheet, previous final frame, and optional previous audio.</p>
          </div>
          <div class="actions">
            <button id="previewClip2" type="button">Preview Endpoint Payload</button>
            <button id="submitClip2" type="button" class="primary">Generate Clip 2</button>
          </div>
        </div>
        <div class="split">
          <div>
            <h3>Clip 2 References</h3>
            <div id="clip2Refs" class="ref-stack"></div>
            <h3>Clip 2 Prompt</h3>
            <pre id="clip2Prompt">Prepare clip 2 assets first.</pre>
          </div>
          <div>
            <h3>Clip 2 Result</h3>
            <label>
              Clip 2 Task ID
              <input id="clip2TaskId" placeholder="Returned by Seedance" />
            </label>
            <div class="actions">
              <button id="pollClip2" type="button">Poll Clip 2</button>
            </div>
            <label>
              Completed Clip 2 Video URL
              <input id="clip2VideoUrl" placeholder="Auto-filled by poll if provider response includes video URL" />
            </label>
            <pre id="clip2Output">No clip 2 task yet.</pre>
          </div>
        </div>
      </section>

      <section id="step-prepare3" class="stage">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Continuation Assets</p>
            <h2>Prepare clip 3 references</h2>
            <p>This downloads the completed clip 2 video and extracts explicit files for clip 3: last frame and audio.</p>
          </div>
          <button id="prepareContinuation3" type="button" class="primary">Prepare Clip 3 Assets</button>
        </div>
        <div class="split">
          <div>
            <label>
              Clip 2 Video URL or Local Path
              <input id="continuation3VideoUrl" placeholder="Paste video URL, data URL, or local file path" />
            </label>
            <pre id="prepare3Output">No continuation assets yet.</pre>
          </div>
          <div>
            <h3>Prepared Assets</h3>
            <div id="continuation3Preview" class="media-preview empty">No extracted last frame/audio yet.</div>
          </div>
        </div>
      </section>

      <section id="step-clip3" class="stage">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Seedance Clip</p>
            <h2>Generate clip 3</h2>
            <p>Clip 3 continues from clip 2 references, then closes with the final hero reveal.</p>
          </div>
          <div class="actions">
            <button id="previewClip3" type="button">Preview Endpoint Payload</button>
            <button id="submitClip3" type="button" class="primary">Generate Clip 3</button>
          </div>
        </div>
        <div class="split">
          <div>
            <h3>Clip 3 References</h3>
            <div id="clip3Refs" class="ref-stack"></div>
            <h3>Clip 3 Prompt</h3>
            <pre id="clip3Prompt">Prepare clip 3 assets first.</pre>
          </div>
          <div>
            <h3>Clip 3 Result</h3>
            <label>
              Clip 3 Task ID
              <input id="clip3TaskId" placeholder="Returned by Seedance" />
            </label>
            <div class="actions">
              <button id="pollClip3" type="button">Poll Clip 3</button>
            </div>
            <label>
              Completed Clip 3 Video URL
              <input id="clip3VideoUrl" placeholder="Auto-filled by poll if provider response includes video URL" />
            </label>
            <pre id="clip3Output">No clip 3 task yet.</pre>
          </div>
        </div>
      </section>

      <section id="step-final" class="stage">
        <div class="stage-head">
          <div>
            <p class="stage-kicker">Final Output</p>
            <h2>Merge generated clips</h2>
            <p>Use the completed clip URLs or local paths, then create one final MP4.</p>
          </div>
          <button id="mergeClips" type="button" class="primary">Merge Final Video</button>
        </div>
        <div class="split">
          <div>
            <label>
              Clip 1 Video URL or Local Path
              <input id="mergeClip1Url" placeholder="Auto-filled from Clip 1" />
            </label>
            <label>
              Clip 2 Video URL or Local Path
              <input id="mergeClip2Url" placeholder="Auto-filled from Clip 2" />
            </label>
            <label id="mergeClip3Field">
              Clip 3 Video URL or Local Path
              <input id="mergeClip3Url" placeholder="Auto-filled from Clip 3" />
            </label>
            <pre id="mergeOutput">No final merge yet.</pre>
          </div>
          <div>
            <h3>Final Video</h3>
            <div id="finalPreview" class="media-preview empty">No final video yet.</div>
          </div>
        </div>
      </section>

      <aside class="audit-panel">
        <div>
          <p class="stage-kicker">Endpoint Audit</p>
          <h2>Payload preview</h2>
          <p>This is the proof of what goes to BytePlus. Check the reference order before spending credits.</p>
        </div>
        <pre id="payloadAudit">Preview a clip payload.</pre>
      </aside>
    </main>

    <template id="refTemplate">
      <div class="source-row">
        <select class="ref-type">
          <option value="image_url">image_url</option>
          <option value="video_url">video_url</option>
          <option value="audio_url">audio_url</option>
        </select>
        <select class="ref-role">
          <option value="reference_image">reference_image</option>
          <option value="reference_video">reference_video</option>
          <option value="reference_audio">reference_audio</option>
        </select>
        <input class="ref-url" placeholder="https://... or data: URL" />
        <span class="ref-meta">URL reference</span>
        <button class="remove-ref" type="button">Remove</button>
      </div>
    </template>

    <script src="/app.js"></script>
  </body>
</html>
