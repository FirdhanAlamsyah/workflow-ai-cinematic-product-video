const refsEl = document.querySelector("#refs");
const refTemplate = document.querySelector("#refTemplate");
const dropZone = document.querySelector("#dropZone");
const fileInput = document.querySelector("#fileInput");
const payloadAuditEl = document.querySelector("#payloadAudit");
const MAX_UI_CLIPS = 3;
const STEP_LABELS = {
  setup: "Brief",
  sheet: "Product Sheet",
  clip1: "Clip 1",
  prepare2: "Prepare Clip 2",
  clip2: "Clip 2",
  prepare3: "Prepare Clip 3",
  clip3: "Clip 3",
  final: "Final Merge"
};

const state = {
  ratio: "9:16",
  ratioMode: "fixed",
  resolution: "720p",
  plan: null,
  productSheet: null,
  continuityByClip: {},
  activeStep: "setup"
};

function show(el, data) {
  if (!el) return;
  el.textContent = typeof data === "string" ? data : JSON.stringify(data, null, 2);
}

function redact(value) {
  if (Array.isArray(value)) return value.map(redact);
  if (value && typeof value === "object") {
    return Object.fromEntries(Object.entries(value).map(([key, val]) => [key, redact(val)]));
  }
  if (typeof value === "string" && value.startsWith("data:")) {
    const comma = value.indexOf(",");
    const meta = comma === -1 ? value.slice(0, 80) : value.slice(0, comma);
    return `${meta},<base64 redacted>`;
  }
  return value;
}

function workflowClipCount() {
  return Math.min(Number(state.plan?.clipCount || 0), MAX_UI_CLIPS);
}

function workflowSteps() {
  if (!state.plan) return ["setup"];

  const clipCount = workflowClipCount();
  const steps = ["setup", "sheet"];
  for (let index = 1; index <= clipCount; index += 1) {
    if (index > 1) steps.push(`prepare${index}`);
    steps.push(`clip${index}`);
  }
  if (clipCount > 1) steps.push("final");
  return steps;
}

function updateVisibleSteps() {
  const allowed = workflowSteps();
  document.querySelectorAll(".step-tab").forEach((button) => {
    const index = allowed.indexOf(button.dataset.step);
    button.hidden = index === -1;
    if (index !== -1) {
      button.textContent = `${index + 1} ${STEP_LABELS[button.dataset.step] || button.dataset.step}`;
    }
  });

  document.querySelectorAll(".stage").forEach((node) => {
    const step = node.id.replace("step-", "");
    node.hidden = !allowed.includes(step);
  });

  document.querySelector("#mergeClip3Field")?.toggleAttribute("hidden", workflowClipCount() < 3);

  if (!allowed.includes(state.activeStep)) {
    goToStep(allowed[0] || "setup");
  }
}

function goToStep(step) {
  const allowed = workflowSteps();
  const nextStep = allowed.includes(step) ? step : allowed[0] || "setup";
  state.activeStep = nextStep;
  document.querySelectorAll(".stage").forEach((node) => node.classList.remove("is-active"));
  document.querySelector(`#step-${nextStep}`)?.classList.add("is-active");
  document.querySelectorAll(".step-tab").forEach((node) => {
    node.classList.toggle("is-active", node.dataset.step === nextStep);
  });
  window.scrollTo({ top: 0, behavior: "smooth" });
}

function addReference(defaults = {}) {
  const node = refTemplate.content.firstElementChild.cloneNode(true);
  node.querySelector(".ref-type").value = defaults.type || "image_url";
  node.querySelector(".ref-role").value = defaults.role || "reference_image";
  node.querySelector(".ref-url").value = defaults.url || "";
  node.querySelector(".ref-meta").textContent =
    defaults.meta || (defaults.url?.startsWith("data:") ? "Local file" : "URL reference");
  node.querySelector(".remove-ref").addEventListener("click", () => node.remove());
  refsEl.appendChild(node);
  return node;
}

function inferReference(file) {
  if (file.type.startsWith("image/")) return { type: "image_url", role: "reference_image" };
  if (file.type.startsWith("video/")) return { type: "video_url", role: "reference_video" };
  if (file.type.startsWith("audio/")) return { type: "audio_url", role: "reference_audio" };
  return null;
}

function fileToDataUrl(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = () => reject(reader.error);
    reader.readAsDataURL(file);
  });
}

async function addFiles(files) {
  for (const file of [...files].filter(Boolean)) {
    const inferred = inferReference(file);
    if (!inferred) {
      show(document.querySelector("#workflowOutput"), { warning: `Unsupported file type: ${file.name || file.type}` });
      continue;
    }
    const dataUrl = await fileToDataUrl(file);
    addReference({
      ...inferred,
      url: dataUrl,
      meta: `${file.name || "pasted file"} | ${file.type || "unknown"} | ${(file.size / 1024 / 1024).toFixed(2)}MB`
    });
  }
}

function collectSourceReferences() {
  return [...document.querySelectorAll(".source-row")]
    .map((row) => ({
      type: row.querySelector(".ref-type").value,
      role: row.querySelector(".ref-role").value,
      url: row.querySelector(".ref-url").value.trim()
    }))
    .filter((ref) => ref.url);
}

function collectWorkflowInput() {
  return {
    brief: document.querySelector("#brief").value.trim(),
    model: document.querySelector("#model").value.trim(),
    ratio: state.ratio,
    ratioMode: state.ratioMode,
    resolution: state.resolution,
    totalDuration: Number(document.querySelector("#totalDuration").value),
    outputSoundMode: document.querySelector("#outputSoundMode").value,
    watermark: document.querySelector("#watermark").checked,
    references: collectSourceReferences()
  };
}

function getClip(index) {
  return state.plan?.clips?.find((clip) => clip.index === index) || null;
}

function productSheetRef() {
  if (!state.productSheet?.dataUrl) return null;
  return {
    type: "image_url",
    role: "reference_image",
    url: state.productSheet.dataUrl,
    label: "@Image1_ProductSheet",
    purpose: "main_product_identity"
  };
}

function clipReferences(clipIndex) {
  const refs = [];
  const sheet = productSheetRef();
  if (sheet) refs.push(sheet);

  const continuity = state.continuityByClip[clipIndex];
  if (clipIndex > 1 && continuity?.lastFrame?.dataUrl) {
    refs.push({
      type: "image_url",
      role: "reference_image",
      url: continuity.lastFrame.dataUrl,
      label: "@Image2_PreviousFinalFrame",
      purpose: "continuity_style_reference"
    });
  }

  if (clipIndex > 1 && document.querySelector("#outputSoundMode").value === "reference" && continuity?.audio?.dataUrl) {
    refs.push({
      type: "audio_url",
      role: "reference_audio",
      url: continuity.audio.dataUrl,
      label: "@Audio1_PreviousClipAudio",
      purpose: "rhythm_energy_reference"
    });
  }

  return refs;
}

function countRefs(refs, type) {
  return refs.filter((ref) => ref.type === type).length;
}

function referenceSlot(refs, index) {
  const ref = refs[index];
  if (ref.type === "image_url") {
    return `Image ${refs.slice(0, index + 1).filter((item) => item.type === "image_url").length}`;
  }
  if (ref.type === "audio_url") {
    return `Audio ${refs.slice(0, index + 1).filter((item) => item.type === "audio_url").length}`;
  }
  if (ref.type === "video_url") {
    return `Video ${refs.slice(0, index + 1).filter((item) => item.type === "video_url").length}`;
  }
  return "Reference";
}

function referenceMapPrompt(clipIndex, refs) {
  const lines = ["Reference map for this Seedance request:"];
  const imageRefs = refs.filter((ref) => ref.type === "image_url");
  const audioRefs = refs.filter((ref) => ref.type === "audio_url");

  if (imageRefs[0]) {
    lines.push("Image 1 = @Image1_ProductSheet. Use Image 1 as the main product identity reference.");
  }

  if (clipIndex > 1 && imageRefs[1]) {
    lines.push("Image 2 = @Image2_PreviousFinalFrame. Use Image 2 only for background, lighting, color palette, camera direction, and atmosphere continuity.");
    lines.push("Do not treat Image 2 as a mandatory first frame. Do not copy Image 2 exactly. Continue the same scene language from Image 2 into a new shot.");
  }

  if (clipIndex > 1 && audioRefs[0]) {
    lines.push("Audio 1 = @Audio1_PreviousClipAudio. Use Audio 1 only as rhythm, pacing, beat, and energy guidance.");
    lines.push("Do not generate a completely different music mood if Audio 1 is provided.");
  }

  lines.push("");
  return lines.join("\n");
}

function buildClipInput(clipIndex) {
  const workflow = collectWorkflowInput();
  const clip = getClip(clipIndex);
  if (!clip) throw new Error(`Clip ${clipIndex} is not available. Generate workflow first.`);

  const refs = clipReferences(clipIndex);
  return {
    model: workflow.model,
    prompt: `${referenceMapPrompt(clipIndex, refs)}${clip.prompt}`,
    ratio: workflow.ratio,
    ratioMode: workflow.ratioMode,
    resolution: workflow.resolution,
    durationMode: "seconds",
    duration: clip.duration,
    outputSoundMode: workflow.outputSoundMode,
    watermark: workflow.watermark,
    buildQuantity: 1,
    references: refs
  };
}

function summarizeClipInput(input) {
  return {
    duration: input.duration,
    outputSoundMode: input.outputSoundMode,
    totalReferences: input.references.length,
    imageReferences: countRefs(input.references, "image_url"),
    audioReferences: countRefs(input.references, "audio_url"),
    videoReferences: countRefs(input.references, "video_url"),
    referenceOrder: input.references.map((ref, index) => ({
      slot: referenceSlot(input.references, index),
      type: ref.type,
      role: ref.role,
      tag: ref.label || "",
      purpose: ref.purpose || ""
    }))
  };
}

function renderReferenceStack(containerId, refs, emptyText) {
  const container = document.querySelector(containerId);
  if (!container) return;
  container.innerHTML = "";
  if (!refs.length) {
    const empty = document.createElement("div");
    empty.className = "ref-card is-empty";
    empty.textContent = emptyText;
    container.appendChild(empty);
    return;
  }

  refs.forEach((ref, index) => {
    const card = document.createElement("div");
    card.className = "ref-card";
    const slot = referenceSlot(refs, index);
    card.innerHTML = `
      <div>
        <strong>${slot}</strong>
        <span>${ref.label || ref.role}</span>
      </div>
      <p>${ref.purpose || ref.role}</p>
    `;
    if (ref.type === "image_url" && ref.url.startsWith("data:")) {
      const img = document.createElement("img");
      img.src = ref.url;
      img.alt = ref.label || slot;
      card.appendChild(img);
    }
    if (ref.type === "audio_url" && ref.url.startsWith("data:")) {
      const audio = document.createElement("audio");
      audio.controls = true;
      audio.src = ref.url;
      card.appendChild(audio);
    }
    container.appendChild(card);
  });
}

function renderAllClipViews() {
  renderReferenceStack("#sheetRefStack", state.productSheet ? [productSheetRef()] : [], "No product sheet reference yet.");

  const clipCount = workflowClipCount();
  for (let index = 1; index <= clipCount; index += 1) {
    const clip = getClip(index);
    if (clip) show(document.querySelector(`#clip${index}Prompt`), clip.prompt);
    renderReferenceStack(
      `#clip${index}Refs`,
      clipReferences(index),
      index === 1 ? "Generate product sheet first." : `Prepare clip ${index} assets first.`
    );
  }
}

function renderWorkflowPlan(plan) {
  renderContinuationSelect(plan);
  const summary = {
    status: "workflow ready",
    totalDuration: plan.totalDuration,
    clipCount: plan.clipCount,
    clipDurations: plan.clips.map((clip) => `${clip.index}: ${clip.duration}s`),
    next: "Generate product sheet"
  };
  show(document.querySelector("#workflowOutput"), summary);
  show(document.querySelector("#productSheetPrompt"), plan.productSheetPrompt);
  updateVisibleSteps();
  renderAllClipViews();
}

function renderContinuationSelect(plan) {
  const select = document.querySelector("#continuationClipIndex");
  if (!select) return;
  select.innerHTML = "";
  const option = document.createElement("option");
  option.value = "2";
  option.textContent = plan.clips.some((clip) => clip.index === 2) ? "Clip 2" : "Clip 2 unavailable for this duration";
  select.appendChild(option);
  select.disabled = true;
}

async function loadConfig() {
  const res = await fetch("/api/config");
  const data = await res.json();
  document.querySelector("#providerStatus").textContent =
    `Seedance ${data.hasApiKey ? "ready" : "missing key"} | OpenAI ${data.hasOpenAIKey ? "ready" : "missing key"} | ${data.model}`;
  document.querySelector("#model").value = data.model;
  updateVisibleSteps();
}

async function generatePlan() {
  show(document.querySelector("#workflowOutput"), { status: "building workflow" });
  const res = await fetch("/api/workflow/plan", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(collectWorkflowInput())
  });
  const data = await res.json();
  if (data.error) {
    show(document.querySelector("#workflowOutput"), data);
    return;
  }
  if (data.clipCount > MAX_UI_CLIPS) {
    show(document.querySelector("#workflowOutput"), {
      error: `This interface currently supports up to ${MAX_UI_CLIPS * 15} seconds / ${MAX_UI_CLIPS} Seedance clips.`,
      requestedClipCount: data.clipCount
    });
    return;
  }
  state.plan = data;
  state.continuityByClip = {};
  renderWorkflowPlan(data);
  goToStep("sheet");
}

async function generateProductSheet() {
  if (!state.plan) await generatePlan();
  if (!state.plan) return;

  const res = await fetch("/api/product-sheet", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({
      ...collectWorkflowInput(),
      prompt: state.plan.productSheetPrompt
    })
  });
  const data = await res.json();
  if (data.error) {
    document.querySelector("#sheetPreview").className = "media-preview empty";
    document.querySelector("#sheetPreview").textContent = data.error;
    return;
  }

  const image = data.images?.[0];
  const src = image?.dataUrl || image?.url;
  if (!src) return;

  state.productSheet = {
    dataUrl: src,
    filePath: image.filePath || "",
    model: data.model,
    size: data.size
  };

  const preview = document.querySelector("#sheetPreview");
  preview.className = "media-preview";
  preview.innerHTML = "";
  const img = document.createElement("img");
  img.src = src;
  img.alt = "Generated product sheet";
  preview.appendChild(img);

  renderAllClipViews();
  goToStep("clip1");
}

async function previewClip(clipIndex) {
  try {
    const input = buildClipInput(clipIndex);
    const res = await fetch("/api/payload-preview", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(input)
    });
    const payload = await res.json();
    show(payloadAuditEl, {
      clip: clipIndex,
      referenceSummary: summarizeClipInput(input),
      payload
    });
  } catch (error) {
    show(payloadAuditEl, { error: error.message });
  }
}

function compactTaskResult(data) {
  if (data.error) return data;
  return {
    count: data.count,
    taskId: data.taskId,
    taskIds: data.taskIds,
    requestSummary: data.jobs?.[0]?.requestSummary || null,
    rawSubmitResponse: data.jobs?.[0]?.submitResponse || null
  };
}

async function submitClip(clipIndex) {
  try {
    if (!state.productSheet?.dataUrl) throw new Error("Generate product sheet first.");
    if (clipIndex > 1 && !state.continuityByClip[clipIndex]?.lastFrame?.dataUrl) {
      throw new Error(`Prepare Clip ${clipIndex} assets first so Image 2 exists.`);
    }

    const input = buildClipInput(clipIndex);
    await previewClip(clipIndex);
    const outputEl = document.querySelector(`#clip${clipIndex}Output`);
    show(outputEl, { status: "submitting", clip: clipIndex });

    const res = await fetch("/api/tasks", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(input)
    });
    const data = await res.json();
    const compact = compactTaskResult(data);
    show(outputEl, compact);
    if (data.taskId) document.querySelector(`#clip${clipIndex}TaskId`).value = data.taskId;
  } catch (error) {
    show(document.querySelector(`#clip${clipIndex}Output`), { error: error.message });
  }
}

function extractFirstVideoUrl(value) {
  if (!value) return "";
  if (typeof value === "string") {
    const looksLikeVideo =
      /^https?:\/\//i.test(value) &&
      (/\.(mp4|mov|webm)(\?|#|$)/i.test(value) || /video/i.test(value));
    return looksLikeVideo ? value : "";
  }
  if (Array.isArray(value)) {
    for (const item of value) {
      const found = extractFirstVideoUrl(item);
      if (found) return found;
    }
    return "";
  }
  if (typeof value === "object") {
    for (const item of Object.values(value)) {
      const found = extractFirstVideoUrl(item);
      if (found) return found;
    }
  }
  return "";
}

async function pollClip(clipIndex) {
  const taskId = document.querySelector(`#clip${clipIndex}TaskId`).value.trim();
  const outputEl = document.querySelector(`#clip${clipIndex}Output`);
  if (!taskId) {
    show(outputEl, { error: "Task ID is required." });
    return;
  }
  show(outputEl, { status: "polling", taskId });
  const res = await fetch(`/api/tasks/${encodeURIComponent(taskId)}`);
  const data = await res.json();
  show(outputEl, data);

  const videoUrl = extractFirstVideoUrl(data);
  if (videoUrl) {
    const clipVideoInput = document.querySelector(`#clip${clipIndex}VideoUrl`);
    const mergeInput = document.querySelector(`#mergeClip${clipIndex}Url`);
    if (clipVideoInput) clipVideoInput.value = videoUrl;
    if (mergeInput) mergeInput.value = videoUrl;

    const nextClipIndex = clipIndex + 1;
    const nextContinuationInput = document.querySelector(
      nextClipIndex === 2 ? "#continuationVideoUrl" : `#continuation${nextClipIndex}VideoUrl`
    );
    if (nextContinuationInput) nextContinuationInput.value = videoUrl;

    const clipCount = workflowClipCount();
    if (clipIndex < clipCount) {
      goToStep(`prepare${nextClipIndex}`);
    } else if (clipCount > 1) {
      goToStep("final");
    }
  }
}

async function prepareContinuationFor(targetClipIndex) {
  const sourceClipIndex = targetClipIndex - 1;
  const continuationInput = document.querySelector(
    targetClipIndex === 2 ? "#continuationVideoUrl" : `#continuation${targetClipIndex}VideoUrl`
  );
  const sourceClipInput = document.querySelector(`#clip${sourceClipIndex}VideoUrl`);
  const outputEl = document.querySelector(targetClipIndex === 2 ? "#prepareOutput" : `#prepare${targetClipIndex}Output`);
  const videoUrl = continuationInput?.value.trim() || sourceClipInput?.value.trim();

  if (!videoUrl) {
    show(outputEl, { error: `Clip ${sourceClipIndex} video URL or local path is required.` });
    return;
  }

  show(outputEl, { status: "extracting continuation assets", targetClipIndex });
  const res = await fetch("/api/continuation-assets", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ videoUrl, targetClipIndex })
  });
  const data = await res.json();
  if (data.error) {
    show(outputEl, data);
    return;
  }

  state.continuityByClip[targetClipIndex] = data;
  if (data.audio?.dataUrl) {
    document.querySelector("#outputSoundMode").value = "reference";
  }

  show(outputEl, redact({
    targetClipIndex,
    lastFrameFile: data.lastFrame?.filePath,
    audioFile: data.audio?.filePath,
    warnings: data.warnings
  }));

  renderContinuationPreview(data, targetClipIndex);
  renderAllClipViews();
  goToStep(`clip${targetClipIndex}`);
}

async function prepareContinuation() {
  await prepareContinuationFor(2);
}

async function mergeFinalClips() {
  const outputEl = document.querySelector("#mergeOutput");
  const clipCount = workflowClipCount();
  const clipUrls = [];

  for (let index = 1; index <= clipCount; index += 1) {
    const mergeInput = document.querySelector(`#mergeClip${index}Url`);
    const clipInput = document.querySelector(`#clip${index}VideoUrl`);
    const url = mergeInput?.value.trim() || clipInput?.value.trim() || "";
    if (mergeInput) mergeInput.value = url;
    clipUrls.push(url);
  }

  if (clipCount < 2) {
    show(outputEl, {
      error: "Final merge is only needed when the workflow has more than one clip."
    });
    return;
  }

  if (clipUrls.some((url) => !url)) {
    show(outputEl, {
      error: `Clip 1 through Clip ${clipCount} video URLs or local paths are required.`
    });
    return;
  }

  show(outputEl, { status: "merging final video" });

  const res = await fetch("/api/merge-clips", {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ clipUrls })
  });
  const data = await res.json();
  show(outputEl, data);

  if (data.outputUrl) {
    const preview = document.querySelector("#finalPreview");
    preview.className = "media-preview";
    preview.innerHTML = "";

    const video = document.createElement("video");
    video.controls = true;
    video.src = data.outputUrl;
    preview.appendChild(video);

    const link = document.createElement("a");
    link.href = data.outputUrl;
    link.target = "_blank";
    link.rel = "noreferrer";
    link.textContent = "Open final MP4";
    preview.appendChild(link);
  }
}

function renderContinuationPreview(data, clipIndex) {
  const preview = document.querySelector(clipIndex === 2 ? "#continuationPreview" : `#continuation${clipIndex}Preview`);
  if (!preview) return;
  preview.className = "media-preview continuation";
  preview.innerHTML = "";

  if (data.lastFrame?.dataUrl) {
    const frame = document.createElement("div");
    frame.className = "asset-preview";
    frame.innerHTML = `<strong>Image 2 / @Image2_PreviousFinalFrame / Clip ${clipIndex}</strong>`;
    const img = document.createElement("img");
    img.src = data.lastFrame.dataUrl;
    img.alt = "Previous clip final frame";
    frame.appendChild(img);
    preview.appendChild(frame);
  }

  if (data.audio?.dataUrl) {
    const audioWrap = document.createElement("div");
    audioWrap.className = "asset-preview";
    audioWrap.innerHTML = `<strong>Audio 1 / @Audio1_PreviousClipAudio / Clip ${clipIndex}</strong>`;
    const audio = document.createElement("audio");
    audio.controls = true;
    audio.src = data.audio.dataUrl;
    audioWrap.appendChild(audio);
    preview.appendChild(audioWrap);
  }
}

function wireSegmented(groupSelector, onSelect) {
  const group = document.querySelector(groupSelector);
  group.addEventListener("click", (event) => {
    const button = event.target.closest("button");
    if (!button) return;
    group.querySelectorAll("button").forEach((item) => item.classList.remove("is-active"));
    button.classList.add("is-active");
    onSelect(button);
  });
}

document.querySelectorAll(".step-tab").forEach((button) => {
  button.addEventListener("click", () => goToStep(button.dataset.step));
});

document.querySelector("#addRef").addEventListener("click", () => addReference());
document.querySelector("#pickFiles").addEventListener("click", () => fileInput.click());
fileInput.addEventListener("change", async () => {
  await addFiles(fileInput.files);
  fileInput.value = "";
});

document.querySelector("#generatePlan").addEventListener("click", generatePlan);
document.querySelector("#generateSheet").addEventListener("click", generateProductSheet);
document.querySelector("#previewClip1").addEventListener("click", () => previewClip(1));
document.querySelector("#submitClip1").addEventListener("click", () => submitClip(1));
document.querySelector("#pollClip1").addEventListener("click", () => pollClip(1));
document.querySelector("#prepareContinuation").addEventListener("click", prepareContinuation);
document.querySelector("#previewClip2").addEventListener("click", () => previewClip(2));
document.querySelector("#submitClip2").addEventListener("click", () => submitClip(2));
document.querySelector("#pollClip2").addEventListener("click", () => pollClip(2));
document.querySelector("#prepareContinuation3").addEventListener("click", () => prepareContinuationFor(3));
document.querySelector("#previewClip3").addEventListener("click", () => previewClip(3));
document.querySelector("#submitClip3").addEventListener("click", () => submitClip(3));
document.querySelector("#pollClip3").addEventListener("click", () => pollClip(3));
document.querySelector("#mergeClips").addEventListener("click", mergeFinalClips);

wireSegmented("#ratioGroup", (button) => {
  if (button.dataset.ratioMode === "smart") {
    state.ratioMode = "smart";
    return;
  }
  state.ratioMode = "fixed";
  state.ratio = button.dataset.ratio;
});

wireSegmented("#resolutionGroup", (button) => {
  state.resolution = button.dataset.resolution;
});

dropZone.addEventListener("dragover", (event) => {
  event.preventDefault();
  dropZone.classList.add("is-dragging");
});

dropZone.addEventListener("dragleave", () => dropZone.classList.remove("is-dragging"));

dropZone.addEventListener("drop", async (event) => {
  event.preventDefault();
  dropZone.classList.remove("is-dragging");
  await addFiles(event.dataTransfer.files);
});

window.addEventListener("paste", async (event) => {
  const files = [...event.clipboardData.files];
  if (files.length) await addFiles(files);
});

updateVisibleSteps();
loadConfig().catch((error) => {
  document.querySelector("#providerStatus").textContent = error.message;
});
