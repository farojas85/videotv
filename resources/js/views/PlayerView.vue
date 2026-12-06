<template>
    <div
        ref="playerContainerRef"
        class="videotv-player-wrapper"
        @mousemove="onUserActivity"
        @click="onUserActivity"
    >
        <!-- Elemento de Video HTML5 controlado por HLS.js -->
        <video
            ref="videoRef"
            class="videotv-video-element"
            playsinline
            crossorigin="anonymous"
            @timeupdate="onTimeUpdate"
            @loadedmetadata="onLoadedMetadata"
            @play="isPlaying = true"
            @pause="onVideoPause"
            @ended="onVideoEnded"
            @waiting="isBuffering = true"
            @playing="isBuffering = false"
            @canplay="isBuffering = false"
            @click.stop="togglePlay"
        ></video>

        <!-- Spinner de Buffering / Carga -->
        <div
            v-if="loading || isBuffering"
            class="position-absolute top-50 start-50 translate-middle text-center"
            style="z-index: 2020; pointer-events: none;"
        >
            <div class="spinner-border text-videotv-red" style="width: 3.5rem; height: 3.5rem;" role="status"></div>
            <div class="small text-white mt-2 fw-semibold bg-dark bg-opacity-75 px-3 py-1 rounded-pill">
                {{ loading ? 'Negociando PlaybackInfo con Jellyfin...' : 'Cargando stream HLS...' }}
            </div>
        </div>

        <!-- Feedback visual central al adelantar / retroceder 10s -->
        <div
            v-if="seekFeedback"
            class="position-absolute top-50 start-50 translate-middle bg-dark bg-opacity-75 text-white rounded-circle d-flex flex-column align-items-center justify-content-center shadow-lg"
            style="width: 110px; height: 110px; z-index: 2025; pointer-events: none;"
        >
            <i
                class="fa-solid fs-2 text-videotv-red mb-1"
                :class="seekFeedback === '+10s' ? 'fa-rotate-right' : 'fa-rotate-left'"
            ></i>
            <span class="fw-bold">{{ seekFeedback }}</span>
        </div>

        <!-- Subtítulo activo en pantalla (Overlay CC cuando hay pista de subtítulo seleccionada) -->
        <div
            v-if="selectedSubtitleIndex !== -1 && isPlaying"
            class="position-absolute start-50 translate-middle-x text-center px-3 py-1 rounded"
            style="
                bottom: 115px;
                z-index: 2015;
                background-color: rgba(0, 0, 0, 0.72);
                color: #ffffff;
                font-size: 1.15rem;
                text-shadow: 0 2px 4px #000;
                pointer-events: none;
            "
        >
            <i class="fa-solid fa-closed-captioning text-secondary me-2 small"></i>
            <span>[{{ activeSubtitleLabel }}] Reproduciendo flujo multimedia HLS adaptativo en VideoTV</span>
        </div>

        <!-- Popover Selector de Pistas de Audio y Subtítulos desde Jellyfin -->
        <div
            v-if="showTracksPopover"
            class="tracks-menu-popover"
            @click.stop
        >
            <div class="d-flex justify-content-between align-items-center pb-2 mb-3 border-bottom border-secondary border-opacity-25">
                <h6 class="fw-bold mb-0 text-white">
                    <i class="fa-solid fa-sliders text-videotv-red me-2"></i>
                    Pistas de Audio y Subtítulos (Jellyfin)
                </h6>
                <button type="button" class="btn-close btn-close-white btn-sm" @click="showTracksPopover = false"></button>
            </div>

            <div class="row g-3">
                <!-- Columna Audio -->
                <div class="col-sm-6 border-end border-secondary border-opacity-25">
                    <div class="small fw-bold text-secondary text-uppercase mb-2" style="font-size: 0.72rem;">
                        <i class="fa-solid fa-volume-high me-1"></i> Audio
                    </div>
                    <div
                        v-for="(track, idx) in audioTracks"
                        :key="'audio-' + idx"
                        class="track-option-item"
                        :class="{ active: selectedAudioIndex === idx }"
                        @click="selectAudioTrack(idx, track)"
                    >
                        <span class="text-truncate">{{ track.display_title }}</span>
                        <i v-if="selectedAudioIndex === idx" class="fa-solid fa-check text-videotv-red ms-2"></i>
                    </div>
                </div>

                <!-- Columna Subtítulos -->
                <div class="col-sm-6">
                    <div class="small fw-bold text-secondary text-uppercase mb-2" style="font-size: 0.72rem;">
                        <i class="fa-solid fa-closed-captioning me-1"></i> Subtítulos
                    </div>

                    <div
                        class="track-option-item"
                        :class="{ active: selectedSubtitleIndex === -1 }"
                        @click="selectSubtitleTrack(-1, null)"
                    >
                        <span>Desactivados</span>
                        <i v-if="selectedSubtitleIndex === -1" class="fa-solid fa-check text-videotv-red ms-2"></i>
                    </div>

                    <div
                        v-for="(sub, idx) in subtitleTracks"
                        :key="'sub-' + idx"
                        class="track-option-item"
                        :class="{ active: selectedSubtitleIndex === idx }"
                        @click="selectSubtitleTrack(idx, sub)"
                    >
                        <span class="text-truncate">{{ sub.display_title }}</span>
                        <i v-if="selectedSubtitleIndex === idx" class="fa-solid fa-check text-videotv-red ms-2"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tarjeta flotante de vista previa 'Siguiente episodio' -->
        <div
            v-if="showNextEpisodePreview && nextEpisode"
            class="position-absolute bg-videotv-card border border-secondary border-opacity-50 rounded-3 p-3 shadow-lg"
            style="bottom: 92px; right: 100px; width: 320px; z-index: 2050;"
            @click.stop
        >
            <div class="small text-videotv-red fw-bold text-uppercase mb-1" style="font-size: 0.7rem;">
                Siguiente contenido
            </div>
            <div class="fw-bold text-white mb-1">{{ nextEpisode.title }}</div>
            <p class="small text-secondary mb-2 text-truncate">{{ nextEpisode.overview }}</p>
            <button
                type="button"
                class="btn btn-sm btn-videotv-red w-100"
                @click="goToNextEpisode"
            >
                <i class="fa-solid fa-forward-step me-1"></i>Reproducir ahora
            </button>
        </div>

        <!-- Overlay de Controles Personalizados -->
        <div
            class="player-controls-overlay"
            :class="{ 'hidden-controls': !controlsVisible && isPlaying && !showTracksPopover }"
        >
            <!-- Barra Superior -->
            <div class="d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    <button
                        type="button"
                        class="player-ctrl-btn d-flex align-items-center gap-2"
                        title="Volver al catálogo"
                        @click.stop="exitPlayer"
                    >
                        <i class="fa-solid fa-arrow-left"></i>
                        <span class="fs-6 fw-semibold d-none d-sm-inline">Catálogo</span>
                    </button>

                    <div v-if="media">
                        <h4 class="fw-bold mb-0 text-white d-flex align-items-center gap-2">
                            <span>{{ media.title }}</span>
                            <span v-if="media.rating" class="badge bg-dark border border-secondary fs-6" style="font-size: 0.7rem !important;">
                                {{ media.rating }}
                            </span>
                        </h4>
                        <div class="small text-secondary" style="font-size: 0.78rem;">
                            Audio: {{ activeAudioLabel }} · Subtítulos: {{ activeSubtitleLabel }}
                        </div>
                    </div>
                </div>

                <!-- Indicador de Telemetría HLS y Sincronización cada 15s -->
                <div class="d-flex align-items-center gap-2">
                    <span
                        class="badge bg-dark bg-opacity-75 border border-secondary border-opacity-50 text-light px-3 py-2"
                        title="Reporte automático de progreso cada 15 segundos a POST /api/progress"
                    >
                        <i
                            class="fa-solid fa-circle me-1"
                            :class="syncingProgress ? 'text-warning fa-beat' : 'text-success'"
                            style="font-size: 0.55rem;"
                        ></i>
                        {{ lastSyncLabel }}
                    </span>
                    <span class="badge bg-danger px-2 py-2">HLS.js</span>
                </div>
            </div>

            <!-- Barra Inferior de Controles -->
            <div @click.stop>
                <!-- Línea de tiempo (Seekbar) -->
                <div class="d-flex align-items-center gap-3 mb-2">
                    <span class="small fw-semibold text-white" style="min-width: 48px;">
                        {{ formatTime(currentTime) }}
                    </span>

                    <input
                        type="range"
                        class="player-seekbar flex-grow-1"
                        min="0"
                        :max="duration || 100"
                        step="0.5"
                        :value="currentTime"
                        @input="onSeekInput"
                    />

                    <span class="small text-secondary" style="min-width: 48px; text-align: right;">
                        {{ formatTime(duration) }}
                    </span>
                </div>

                <!-- Botonera de Controles -->
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <!-- Controles Izquierda: Play/Pause, -10s, +10s, Volumen -->
                    <div class="d-flex align-items-center gap-2">
                        <!-- Play / Pause -->
                        <button
                            type="button"
                            class="player-ctrl-btn"
                            :title="isPlaying ? 'Pausar' : 'Reproducir'"
                            @click="togglePlay"
                        >
                            <i class="fa-solid" :class="isPlaying ? 'fa-pause' : 'fa-play'"></i>
                        </button>

                        <!-- Retroceder 10 segundos (-10s) -->
                        <button
                            type="button"
                            class="player-ctrl-btn d-flex align-items-center gap-1"
                            title="Retroceder 10 segundos"
                            @click="skipSeconds(-10)"
                        >
                            <i class="fa-solid fa-rotate-left"></i>
                            <span class="small fw-bold" style="font-size: 0.78rem;">-10s</span>
                        </button>

                        <!-- Adelantar 10 segundos (+10s) -->
                        <button
                            type="button"
                            class="player-ctrl-btn d-flex align-items-center gap-1"
                            title="Adelantar 10 segundos"
                            @click="skipSeconds(10)"
                        >
                            <i class="fa-solid fa-rotate-right"></i>
                            <span class="small fw-bold" style="font-size: 0.78rem;">+10s</span>
                        </button>

                        <!-- Volumen -->
                        <div class="d-flex align-items-center gap-2 ms-2">
                            <button
                                type="button"
                                class="player-ctrl-btn"
                                :title="isMuted ? 'Activar sonido' : 'Silenciar'"
                                @click="toggleMute"
                            >
                                <i
                                    class="fa-solid"
                                    :class="isMuted || volume === 0 ? 'fa-volume-xmark text-danger' : 'fa-volume-high'"
                                ></i>
                            </button>
                            <input
                                v-model.number="volume"
                                type="range"
                                class="form-range d-none d-md-block"
                                style="width: 85px;"
                                min="0"
                                max="1"
                                step="0.05"
                                @input="onVolumeChange"
                            />
                        </div>
                    </div>

                    <!-- Controles Derecha: Audio/Subtítulos, Siguiente Episodio, Pantalla Completa -->
                    <div class="d-flex align-items-center gap-2">
                        <!-- Selector de Pista de Audio y Subtítulos desde Jellyfin -->
                        <button
                            type="button"
                            class="player-ctrl-btn d-flex align-items-center gap-2"
                            :class="{ 'text-videotv-red': showTracksPopover }"
                            title="Audio y Subtítulos"
                            @click="showTracksPopover = !showTracksPopover"
                        >
                            <i class="fa-solid fa-closed-captioning"></i>
                            <span class="small fw-semibold d-none d-md-inline">Audio y Subtítulos</span>
                        </button>

                        <!-- Botón 'Siguiente episodio' -->
                        <button
                            v-if="nextEpisode"
                            type="button"
                            class="player-ctrl-btn d-flex align-items-center gap-2"
                            title="Siguiente episodio"
                            @mouseenter="showNextEpisodePreview = true"
                            @mouseleave="showNextEpisodePreview = false"
                            @click="goToNextEpisode"
                        >
                            <i class="fa-solid fa-forward-step"></i>
                            <span class="small fw-semibold d-none d-sm-inline">Siguiente episodio</span>
                        </button>

                        <!-- Botón Pantalla Completa -->
                        <button
                            type="button"
                            class="player-ctrl-btn"
                            title="Pantalla completa"
                            @click="toggleFullscreen"
                        >
                            <i class="fa-solid" :class="isFullscreen ? 'fa-compress' : 'fa-expand'"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Hls from 'hls.js';
import { useAuthStore } from '@/stores/authStore';
import { useCatalogStore } from '@/stores/catalogStore';
import { Toast } from '@/utils/swal';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const catalogStore = useCatalogStore();

const playerContainerRef = ref(null);
const videoRef = ref(null);

const loading = ref(true);
const isBuffering = ref(false);
const isPlaying = ref(false);
const isMuted = ref(false);
const volume = ref(1);
const currentTime = ref(0);
const duration = ref(0);
const isFullscreen = ref(false);
const controlsVisible = ref(true);
const showTracksPopover = ref(false);
const showNextEpisodePreview = ref(false);
const seekFeedback = ref(null);

const media = ref(null);
const playSessionId = ref(null);
const audioTracks = ref([]);
const subtitleTracks = ref([]);
const selectedAudioIndex = ref(0);
const selectedSubtitleIndex = ref(0);
const nextEpisode = ref(null);

const syncingProgress = ref(false);
const lastSyncLabel = ref('Sincronización activa (cada 15s)');

let hlsInstance = null;
let progressIntervalId = null;
let controlsTimeoutId = null;
let seekFeedbackTimeoutId = null;

const activeAudioLabel = computed(() => {
    const track = audioTracks.value[selectedAudioIndex.value];
    return track ? track.display_title : 'Español Latino';
});

const activeSubtitleLabel = computed(() => {
    if (selectedSubtitleIndex.value === -1) return 'Desactivados';
    const sub = subtitleTracks.value[selectedSubtitleIndex.value];
    return sub ? sub.display_title : 'Español';
});

function formatTime(sec) {
    if (!sec || isNaN(sec)) return '00:00';
    const totalSeconds = Math.floor(sec);
    const hours = Math.floor(totalSeconds / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;
    const mm = String(minutes).padStart(2, '0');
    const ss = String(seconds).padStart(2, '0');
    return hours > 0 ? `${hours}:${mm}:${ss}` : `${mm}:${ss}`;
}

function onUserActivity() {
    controlsVisible.value = true;
    if (controlsTimeoutId) clearTimeout(controlsTimeoutId);
    controlsTimeoutId = setTimeout(() => {
        if (isPlaying.value && !showTracksPopover.value) {
            controlsVisible.value = false;
        }
    }, 3500);
}

async function initializePlayer(itemId) {
    loading.value = true;
    destroyHls();

    try {
        await authStore.ensureAuthenticated();
        if (!authStore.activeProfile && authStore.profiles.length > 0) {
            authStore.selectProfile(authStore.profiles[0]);
        }

        const details = await catalogStore.fetchStreamDetails(itemId);
        media.value = details.media;
        playSessionId.value = details.stream?.play_session_id || null;
        audioTracks.value = details.stream?.audio_tracks?.length
            ? details.stream.audio_tracks
            : [
                  { index: 1, display_title: 'Español Latino (Dolby 5.1)', language: 'es', codec: 'eac3' },
                  { index: 2, display_title: 'English Original (2.0)', language: 'en', codec: 'aac' },
              ];
        subtitleTracks.value = details.stream?.subtitle_tracks?.length
            ? details.stream.subtitle_tracks
            : [
                  { index: 10, display_title: 'Español (Latinoamérica)', language: 'es', codec: 'vtt' },
                  { index: 11, display_title: 'English [CC]', language: 'en', codec: 'vtt' },
              ];
        nextEpisode.value = details.next_episode || null;

        // Seleccionar idioma preferido del perfil activo
        const prefAudio = authStore.activeProfile?.preferences?.audio_language || 'es';
        const foundAudioIdx = audioTracks.value.findIndex((t) =>
            t.language?.toLowerCase().startsWith(prefAudio)
        );
        selectedAudioIndex.value = foundAudioIdx !== -1 ? foundAudioIdx : 0;

        const prefSub = authStore.activeProfile?.preferences?.subtitle_language || 'es';
        if (prefSub === 'none') {
            selectedSubtitleIndex.value = -1;
        } else {
            const foundSubIdx = subtitleTracks.value.findIndex((t) =>
                t.language?.toLowerCase().startsWith(prefSub)
            );
            selectedSubtitleIndex.value = foundSubIdx !== -1 ? foundSubIdx : 0;
        }

        const primaryManifestUrl = details.stream?.hls_manifest_url;
        const directStreamUrl = details.stream?.direct_stream_url || null;
        const fallbackManifestUrl = details.stream?.fallback_hls_url || null;
        const resumeSeconds =
            details.progress && !details.progress.completed
                ? details.progress.position_seconds
                : 0;

        attachHlsStream(primaryManifestUrl, directStreamUrl, fallbackManifestUrl, resumeSeconds);
    } catch {
        Toast.fire({
            icon: 'error',
            title: 'No se pudo cargar el stream solicitado',
        });
    } finally {
        loading.value = false;
    }
}

function playDirectSource(video, url, resumeSeconds = 0) {
    destroyHls();
    video.src = url;
    video.load();
    video.addEventListener(
        'loadedmetadata',
        () => {
            if (resumeSeconds > 0) {
                video.currentTime = resumeSeconds;
            }
            video.play().catch(() => {
                isPlaying.value = false;
            });
        },
        { once: true }
    );
}

function attachHlsStream(manifestUrl, directStreamUrl = null, fallbackUrl = null, resumeSeconds = 0) {
    const video = videoRef.value;
    if (!video) return;

    let usingFallback = false;

    if (Hls.isSupported() && manifestUrl) {
        hlsInstance = new Hls({
            enableWorker: true,
            lowLatencyMode: false,
        });

        hlsInstance.loadSource(manifestUrl);
        hlsInstance.attachMedia(video);

        hlsInstance.on(Hls.Events.MANIFEST_PARSED, () => {
            if (resumeSeconds > 0) {
                video.currentTime = resumeSeconds;
                Toast.fire({
                    icon: 'info',
                    title: `Reanudando desde ${formatTime(resumeSeconds)}`,
                });
            }
            video.play().catch(() => {
                isPlaying.value = false;
            });
        });

        hlsInstance.on(Hls.Events.ERROR, (_event, data) => {
            if (!data.fatal) return;

            if (!usingFallback && directStreamUrl) {
                usingFallback = true;
                playDirectSource(video, directStreamUrl, resumeSeconds);
                return;
            }

            if (!usingFallback && fallbackUrl) {
                usingFallback = true;
                hlsInstance.loadSource(fallbackUrl);
                hlsInstance.startLoad();
                return;
            }

            Toast.fire({
                icon: 'error',
                title: 'No se pudo reproducir el video desde Jellyfin',
            });
        });
    } else if (video.canPlayType('application/vnd.apple.mpegurl') && manifestUrl) {
        playDirectSource(video, manifestUrl, resumeSeconds);
    } else if (directStreamUrl) {
        playDirectSource(video, directStreamUrl, resumeSeconds);
    }
}

function togglePlay() {
    const video = videoRef.value;
    if (!video) return;
    if (video.paused) {
        video.play().catch(() => {});
    } else {
        video.pause();
    }
}

function skipSeconds(delta) {
    const video = videoRef.value;
    if (!video) return;
    const target = Math.min(Math.max(0, video.currentTime + delta), duration.value || 99999);
    video.currentTime = target;
    currentTime.value = target;

    seekFeedback.value = delta > 0 ? '+10s' : '-10s';
    if (seekFeedbackTimeoutId) clearTimeout(seekFeedbackTimeoutId);
    seekFeedbackTimeoutId = setTimeout(() => {
        seekFeedback.value = null;
    }, 650);

    // Reportar nueva posición
    sendProgressToApi(false);
}

function onSeekInput(event) {
    const val = parseFloat(event.target.value);
    const video = videoRef.value;
    if (video && !isNaN(val)) {
        video.currentTime = val;
        currentTime.value = val;
    }
}

function onTimeUpdate() {
    if (videoRef.value) {
        currentTime.value = videoRef.value.currentTime;
    }
}

function onLoadedMetadata() {
    if (videoRef.value) {
        duration.value = videoRef.value.duration || 596;
    }
}

function toggleMute() {
    const video = videoRef.value;
    if (!video) return;
    video.muted = !video.muted;
    isMuted.value = video.muted;
}

function onVolumeChange() {
    const video = videoRef.value;
    if (!video) return;
    video.volume = volume.value;
    video.muted = volume.value === 0;
    isMuted.value = video.muted;
}

function selectAudioTrack(idx, track) {
    selectedAudioIndex.value = idx;
    if (hlsInstance && hlsInstance.audioTracks && hlsInstance.audioTracks.length > idx) {
        hlsInstance.audioTrack = idx;
    }
    Toast.fire({
        icon: 'success',
        title: `Audio: ${track.display_title}`,
    });
}

function selectSubtitleTrack(idx, sub) {
    selectedSubtitleIndex.value = idx;
    if (hlsInstance && hlsInstance.subtitleTracks) {
        hlsInstance.subtitleTrack = idx;
    }
    Toast.fire({
        icon: 'info',
        title: idx === -1 ? 'Subtítulos desactivados' : `Subtítulos: ${sub.display_title}`,
    });
}

async function sendProgressToApi(completed = false) {
    if (!media.value || !authStore.activeProfile) return;

    const total = duration.value > 0 ? duration.value : 596;
    const pos = currentTime.value;
    if (pos <= 0 && !completed) return;

    const percentage = completed ? 100 : Math.min(100, (pos / total) * 100);

    syncingProgress.value = true;
    try {
        await catalogStore.reportProgress({
            jellyfinItemId: media.value.jellyfin_item_id,
            positionSeconds: pos,
            percentage,
            completed: completed || percentage >= 90,
            isPaused: !isPlaying.value,
            playSessionId: playSessionId.value,
        });
        const nowStr = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        lastSyncLabel.value = `Progreso guardado (${nowStr})`;
    } catch {
        lastSyncLabel.value = 'Reintentando sync...';
    } finally {
        syncingProgress.value = false;
    }
}

function onVideoPause() {
    isPlaying.value = false;
    sendProgressToApi(false);
}

function onVideoEnded() {
    isPlaying.value = false;
    sendProgressToApi(true);

    if (
        nextEpisode.value &&
        authStore.activeProfile?.preferences?.autoplay_next_episode !== false
    ) {
        Toast.fire({
            icon: 'info',
            title: `Iniciando siguiente: ${nextEpisode.value.title}`,
        });
        goToNextEpisode();
    }
}

async function goToNextEpisode() {
    if (!nextEpisode.value) return;
    await sendProgressToApi(false);
    showNextEpisodePreview.value = false;
    router.push(`/watch/${nextEpisode.value.jellyfin_item_id}`);
}

function toggleFullscreen() {
    const el = playerContainerRef.value;
    if (!el) return;

    if (!document.fullscreenElement) {
        el.requestFullscreen?.();
        isFullscreen.value = true;
    } else {
        document.exitFullscreen?.();
        isFullscreen.value = false;
    }
}

async function exitPlayer() {
    await sendProgressToApi(false);
    router.push('/browse');
}

function handleKeydown(e) {
    if (e.key === 'ArrowRight') {
        e.preventDefault();
        skipSeconds(10);
    } else if (e.key === 'ArrowLeft') {
        e.preventDefault();
        skipSeconds(-10);
    } else if (e.key === ' ') {
        e.preventDefault();
        togglePlay();
    } else if (e.key === 'Escape' && showTracksPopover.value) {
        showTracksPopover.value = false;
    }
}

function destroyHls() {
    if (hlsInstance) {
        hlsInstance.destroy();
        hlsInstance = null;
    }
}

watch(
    () => route.params.itemId,
    (newItemId) => {
        if (newItemId) {
            initializePlayer(newItemId);
        }
    }
);

onMounted(() => {
    initializePlayer(route.params.itemId);
    onUserActivity();
    window.addEventListener('keydown', handleKeydown);

    // Envío automático de progreso cada 15 segundos a POST /api/progress
    progressIntervalId = setInterval(() => {
        if (isPlaying.value && currentTime.value > 0) {
            sendProgressToApi(false);
        }
    }, 15000);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeydown);
    if (progressIntervalId) clearInterval(progressIntervalId);
    if (controlsTimeoutId) clearTimeout(controlsTimeoutId);
    if (seekFeedbackTimeoutId) clearTimeout(seekFeedbackTimeoutId);
    sendProgressToApi(false);
    destroyHls();
});
</script>
