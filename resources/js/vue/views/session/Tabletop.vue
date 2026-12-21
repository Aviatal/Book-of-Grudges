<template>
    <div class="game-container">
        <div v-if="hasDrawingPermission && !isMobile" class="toolbar shadow-lg">
            <div class="tool-group">
                <button :class="{ active: activeTool === 'select' }" @click="activeTool = 'select'">🏹 Tokeny</button>
                <button :class="{ active: activeTool === 'select-draw' }" @click="activeTool = 'select-draw'">🛠️ Edytuj</button>
            </div>
            <div class="tool-group">
                <button :class="{ active: activeTool === 'pen' }" @click="activeTool = 'pen'">✏️ Pisak</button>
                <button :class="{ active: activeTool === 'rect' }" @click="activeTool = 'rect'">⬜ Prostokąt</button>
                <button :class="{ active: activeTool === 'eraser' }" @click="activeTool = 'eraser'">🧹 Gumka</button>
                <button v-if="clearableDrawings.length > 0" title="Usuń wszystkie linie i prostokąty" @click="clearAllDrawings">
                    🗑 Usuń rysunki ({{ clearableDrawings.length }})
                </button>
            </div>
            <div v-if="activeTool === 'eraser'" class="tool-group">
                <button
                    v-for="size in eraserSizes"
                    :key="size.value"
                    :class="{ active: eraserSize === size.value }"
                    :title="`Rozmiar gumki: ${size.value}px`"
                    @click="eraserSize = size.value"
                >{{ size.label }}</button>
            </div>
            <button
                v-if="activeTool === 'select-draw' && selectedDrawingIds.length > 0"
                class="delete-selected-btn"
                @click="bulkDeleteSelectedDrawings"
            >🗑 Usuń zaznaczone ({{ selectedDrawingIds.length }})</button>
            <button
                v-if="activeTool === 'select-draw' && selectedRemovableTokens.length > 0"
                class="delete-selected-btn"
                @click="bulkRemoveSelectedTokens"
            >🗑 Zdejmij tokeny z mapy ({{ selectedRemovableTokens.length }})</button>
            <button :class="{ active: activeTool === 'ping' }" @click="activeTool = 'ping'">📍 Ping</button>
            <div v-if="hasDrawingPermission" class="tool-group">
                <button :class="{ active: activeTool === 'fog' }" @click="activeTool = 'fog'" title="Mgła Wojny">🌫️ Mgła</button>
            </div>
            <template v-if="hasDrawingPermission && activeTool === 'fog'">
                <div class="tool-group">
                    <button :class="{ active: fogMode === 'reveal' }" @click="fogMode = 'reveal'" title="Rysuj obszary widoczne dla graczy">🔍 Odkryj</button>
                    <button :class="{ active: fogMode === 'hide' }" @click="fogMode = 'hide'" title="Zaciemnij ponownie zaznaczony obszar">🌑 Zaciemnij</button>
                </div>
                <button @click="toggleFog" :class="{ active: fogEnabled }" :title="fogEnabled ? 'Wyłącz mgłę dla wszystkich' : 'Włącz mgłę dla wszystkich'">
                    {{ fogEnabled ? '🔒 Wyłącz' : '🔓 Włącz' }}
                </button>
                <button v-if="fogShapes.length > 0" @click="clearFogShapes" title="Usuń wszystkie obszary (odkryte i zaciemnione)">
                    🗑 Wyczyść ({{ fogShapes.length }})
                </button>
            </template>
            <button
                v-if="hasDrawingPermission && fogEnabled"
                @click="gmFogVisible = !gmFogVisible"
                :class="{ active: gmFogVisible }"
                :title="gmFogVisible ? 'Wróć do widoku MG (z mgłą)' : 'Podgląd pełnej mapy bez mgły'"
            >{{ gmFogVisible ? '🌑 Widok MG' : '👁️ Pełny widok' }}</button>
            <div class="zoom-control">
                <button class="zoom-btn" @click="stageScale = Math.min(8, stageScale * 1.12)" title="Powiększ">＋</button>
                <span class="zoom-label" @click="stageScale = 1; stagePos = { x: 0, y: 0 }" title="Kliknij, aby zresetować zoom">{{ Math.round(stageScale * 100) }}%</span>
                <button class="zoom-btn" @click="stageScale = Math.max(0.1, stageScale / 1.12)" title="Oddal">－</button>
            </div>
            <div v-if="activeTool === 'ping'" class="color-picker">
                <div
                    v-for="color in colors"
                    :key="color.value"
                    class="color-dot"
                    :style="{ backgroundColor: color.value, border: pingColor === color.value ? '2px solid white' : 'none' }"
                    @click="pingColor = color.value"
                ></div>
            </div>
        </div>

        <FloatingPanel
            panel-id="chat"
            title="📜 Komunikaty sesji"
            :default-pos="panelDefaults.chat.pos"
            :default-size="panelDefaults.chat.size"
            :min-width="260"
            :min-height="160"
            :mobile-fullscreen="isMobile"
        >
            <template #header-actions>
                <a
                    :href="`/karta-postaci/${userId}`"
                    target="_blank"
                    rel="noopener"
                    class="hero-sheet-link"
                    title="Otwórz kartę bohatera w nowej karcie"
                >📋</a>
            </template>
            <MessageThread
                :messages="messages"
                :user-id="userId"
                :hero-id="heroId"
                :fortune-points="fortunePoints"
                :luck-busy="isSpendingLuck"
                @spend-luck="spendLuckOnRoll"
            />

            <div v-if="isRolling" class="dice-overlay">
                <div class="dice-overlay-die">🎲</div>
                <div class="dice-overlay-label">Rzut na inicjatywę...</div>
            </div>

            <div class="chat-input-area">
                <input
                    v-model="newMessage"
                    @keyup.enter="sendMessage"
                    placeholder="Napisz wiadomość..."
                    type="text"
                />
                <button @click="sendMessage">➤</button>
            </div>

            <RollPicker
                :skills="skills"
                :characteristics="orderedHeroCharacteristics"
                :is-loading-skills="isLoadingSkills"
                :disabled="isRollingSkill || isRollingDice"
                :can-test-skills="heroId > 0"
                :damage-reduction-url="heroId > 0 ? `/session/heroes/${heroId}/damage-reduction` : undefined"
                @ensure-skills-loaded="ensureSkillsLoaded"
                @roll-characteristic="rollCharacteristic"
                @roll-skill="rollSkill"
                @roll-dice="rollDice"
                :weapons="weapons"
                :is-loading-weapons="isLoadingWeapons"
                @load-weapons="loadWeapons"
                @roll-attack="rollAttack"
                :spell-book="spellBook"
                @load-spells="loadSpells"
                @roll-spell="rollSpell"
            >
                <template v-if="heroId" #actions>
                    <SpendFatePoint :hero-id="heroId" compact />
                </template>
            </RollPicker>
        </FloatingPanel>

        <PrivateChatPanel :campaign-id="campaignId" :user-id="userId" :is-gm="isGm" :has-hero="heroId > 0" :is-mobile="isMobile" />

        <!-- Panel warstw -->
        <FloatingPanel
            v-if="hasDrawingPermission && !isMobile"
            panel-id="layers"
            title="🗂 Warstwy"
            :default-pos="{ x: 10, y: 62 }"
            :default-size="{ w: 220, h: 320 }"
            :min-width="180"
            :min-height="120"
        >
            <div class="layer-list-body">
            <div
                v-for="layer in mapLayers"
                :key="layer.id"
                class="layer-row"
                :class="{ 'layer-active': activeLayerId === layer.id }"
                @click="setActiveLayer(layer.id)"
            >
                <span
                    class="layer-color-dot"
                    :style="{ backgroundColor: layer.color }"
                ></span>
                <span class="layer-name">{{ layer.name }}</span>
                <div class="layer-actions" @click.stop>
                    <button
                        class="layer-icon-btn"
                        :title="layer.visible ? 'Ukryj' : 'Pokaż'"
                        @click="layer.visible = !layer.visible"
                    >{{ layer.visible ? '👁' : '🚫' }}</button>
                    <button
                        class="layer-icon-btn"
                        :title="layer.locked ? 'Odblokuj' : 'Zablokuj'"
                        @click="layer.locked = !layer.locked"
                    >{{ layer.locked ? '🔒' : '🔓' }}</button>
                    <button
                        v-if="selectedShapeId !== null && activeLayerId !== layer.id"
                        class="layer-move-btn"
                        title="Przenieś zaznaczony element tutaj"
                        @click="moveSelectedDrawingToLayer(layer.id)"
                    >📤</button>
                </div>
            </div>

            <div class="layers-divider"></div>

            <!-- Warstwa tokenów (zawsze widoczna) -->
            <div
                class="layer-row"
                :class="{ 'layer-active': activeLayerId === 'tokens' }"
                @click="setActiveLayer('tokens')"
            >
                <span class="layer-color-dot" style="background:#d4af37"></span>
                <span class="layer-name">🏹 Tokeny</span>
                <div class="layer-actions" @click.stop>
                    <button
                        class="layer-icon-btn"
                        :title="tokenLayerVisible ? 'Ukryj' : 'Pokaż'"
                        @click="tokenLayerVisible = !tokenLayerVisible"
                    >{{ tokenLayerVisible ? '👁' : '🚫' }}</button>
                    <button
                        class="layer-icon-btn"
                        :title="tokenLayerLocked ? 'Odblokuj' : 'Zablokuj'"
                        @click="tokenLayerLocked = !tokenLayerLocked"
                    >{{ tokenLayerLocked ? '🔒' : '🔓' }}</button>
                </div>
            </div>
            </div><!-- /layer-list-body -->
        </FloatingPanel>

        <!-- Schowek -->
        <FloatingPanel
            v-if="hasDrawingPermission && !isMobile"
            panel-id="stash"
            :title="`🗃 Schowek${assets.length ? ' (' + assets.length + ')' : ''}`"
            :default-pos="panelDefaults.stash.pos"
            :default-size="{ w: 360, h: 320 }"
            :min-width="240"
            :min-height="120"
            start-minimized
        >
            <div class="stash-body">
                <div class="stash-upload">
                    <select v-model="uploadAssetType" class="stash-type-select">
                        <option value="image">🖼 Obraz</option>
                        <option value="map">🗺 Mapa</option>
                        <option value="token">🏹 Token</option>
                    </select>
                    <label class="stash-upload-btn" :class="{ 'stash-uploading': isUploadingAsset }">
                        {{ isUploadingAsset ? '⏳' : '+ Dodaj plik' }}
                        <input type="file" accept="image/*" style="display:none" :disabled="isUploadingAsset" @change="uploadAsset" />
                    </label>
                </div>
                <div class="stash-grid">
                    <div
                        v-for="asset in assets"
                        :key="asset.id"
                        class="stash-item"
                        :title="asset.name"
                        draggable="true"
                        @dragstart="(e) => onAssetDragStart(e, asset)"
                    >
                        <img :src="asset.file_url" class="stash-thumb" :alt="asset.name" />
                        <div class="stash-item-footer">
                            <span class="stash-item-name">{{ asset.name }}</span>
                            <button class="stash-item-delete" @click.stop="deleteAsset(asset)" title="Usuń">✕</button>
                        </div>
                        <span class="stash-type-badge">{{ asset.type }}</span>
                    </div>
                    <div v-if="assets.length === 0" class="stash-empty">Brak zasobów</div>
                </div>
            </div>
        </FloatingPanel>

        <!-- Schowek tokenów NPC -->
        <FloatingPanel
            v-if="hasDrawingPermission && npcTokens.length > 0 && !isMobile"
            panel-id="npc-stash"
            :title="`🧟 Tokeny NPC (${npcTokens.length})`"
            :default-pos="panelDefaults.npcStash.pos"
            :default-size="{ w: 300, h: 420 }"
            :min-width="220"
            :min-height="120"
            start-minimized
        >
            <div class="npc-stash-body">
                <input
                    v-model="npcSearch"
                    class="npc-search"
                    placeholder="🔍 Szukaj..."
                    @click.stop
                />
                <div class="npc-filter">
                    <button :class="{ active: npcMapFilter === 'all' }" @click.stop="npcMapFilter = 'all'">Wszystkie</button>
                    <button :class="{ active: npcMapFilter === 'on' }" @click.stop="npcMapFilter = 'on'">📍 Na mapie</button>
                    <button :class="{ active: npcMapFilter === 'off' }" @click.stop="npcMapFilter = 'off'">Poza mapą</button>
                </div>
                <div class="npc-stash-scroll">
                    <div
                        v-for="token in filteredNpcTokens"
                        :key="token.id"
                        class="npc-token-item"
                        :class="{ 'npc-on-map': token.on_map }"
                        :draggable="!token.on_map"
                        :title="token.name"
                        @dragstart="(e) => !token.on_map && onNpcTokenDragStart(e, token)"
                    >
                        <div class="npc-token-avatar">
                            <img v-if="token.image" :src="token.image_url" :alt="token.name" />
                            <span v-else class="npc-token-placeholder">🧟</span>
                        </div>
                        <div class="npc-token-info">
                            <span class="npc-token-name">{{ token.name }}</span>
                            <span v-if="token.on_map" class="npc-on-map-badge">📍 Na mapie</span>
                            <NpcWoundsCounter v-if="hasDrawingPermission" :token="token" />
                        </div>
                        <div class="npc-token-actions">
                            <button
                                class="npc-action-btn"
                                title="Podgląd karty postaci"
                                @click.stop="selectedNpcToken = token"
                            >📋</button>
                            <button
                                class="npc-action-btn"
                                title="Duplikuj token"
                                @click.stop="duplicateNpcToken(token)"
                            >⧉</button>
                            <button
                                v-if="token.on_map"
                                class="npc-remove-btn"
                                title="Zdejmij z mapy"
                                @click.stop="removeNpcTokenFromMap(token)"
                            >✕</button>
                        </div>
                    </div>
                    <div v-if="filteredNpcTokens.length === 0" class="stash-empty">Brak wyników</div>
                </div>
            </div>
        </FloatingPanel>

        <CombatBoard
            v-if="showCombatBoard && !isMobile"
            :can-draw="hasDrawingPermission"
            :tokens="tokens"
            :hero-id="heroId"
            :campaign-id="props.campaignId"
        />

        <div v-show="!showCombatBoard && !isMobile" class="stage-wrapper" :class="{ 'cursor-grab': isPanning }" @dragover="onCanvasDragOver" @drop="onCanvasDrop" @mouseleave="eraserCursor = null">
        <v-stage
            ref="stageRef"
            :config="stageConfig"
            @mousedown="handleStageMouseDown"
            @mousemove="handleStageMouseMove"
            @mouseup="handleStageMouseUp"
            @wheel="handleWheel"
        >
            <!-- Osobna v-layer dla każdej warstwy rysunków -->
            <v-layer
                v-for="layer in mapLayers"
                :key="layer.id"
                :config="{ visible: layer.visible }"
            >
                <template v-for="draw in drawingsByLayer[layer.id]" :key="draw.id">
                    <v-image
                        v-if="draw.type === 'image' && loadedDrawingImages[draw.id]"
                        :config="{
                            ...draw,
                            id: String(draw.id),
                            image: loadedDrawingImages[draw.id],
                            stroke: selectedDrawingIds.includes(draw.id) ? '#00a1ff' : undefined,
                            strokeWidth: selectedDrawingIds.includes(draw.id) ? 3 : 0,
                            draggable: hasDrawingPermission && !layer.locked && (activeTool === 'select-draw' || activeTool === 'select')
                        }"
                        @click="(e) => handleShapeClick(e, draw.id, layer.id)"
                        @dragmove="(e) => handleImageDragMove(e, draw)"
                        @transform="(e) => shareDrawingNode(e, draw)"
                        @transformend="(e) => handleTransformEnd(e, draw)"
                        @dragend="(e) => handleImageDragEnd(e, draw)"
                    />
                    <v-text
                        v-if="draw.type === 'image' && draw.label && loadedDrawingImages[draw.id]"
                        :config="{
                            text: draw.label,
                            x: draw.x,
                            y: draw.y + (draw.height ?? 0) * (draw.scaleY ?? 1) + 4,
                            width: (draw.width ?? 100) * (draw.scaleX ?? 1),
                            align: 'center',
                            fontSize: 12,
                            fill: 'white',
                            fontStyle: 'bold',
                            shadowColor: 'black',
                            shadowBlur: 4,
                            listening: false
                        }"
                    />
                    <v-line
                        v-if="draw.type === 'pen'"
                        :config="{
                            ...draw,
                            id: String(draw.id),
                            stroke: selectedDrawingIds.includes(draw.id) ? '#00a1ff' : draw.stroke,
                            strokeWidth: selectedDrawingIds.includes(draw.id) ? (draw.strokeWidth ?? 3) + 2 : draw.strokeWidth,
                            draggable: hasDrawingPermission && !layer.locked && activeTool === 'select-draw' && selectedDrawingIds.length <= 1
                        }"
                        @click="(e) => handleShapeClick(e, draw.id, layer.id)"
                        @dragmove="(e) => shareDrawingNode(e, draw)"
                        @dragend="(e) => handleTransformEnd(e, draw)"
                    />
                    <v-rect
                        v-if="draw.type === 'rect'"
                        :config="{
                            ...draw,
                            id: String(draw.id),
                            stroke: selectedDrawingIds.includes(draw.id) ? '#00a1ff' : draw.stroke,
                            strokeWidth: selectedDrawingIds.includes(draw.id) ? (draw.strokeWidth ?? 2) + 2 : draw.strokeWidth,
                            draggable: hasDrawingPermission && !layer.locked && activeTool === 'select-draw' && selectedDrawingIds.length <= 1
                        }"
                        @click="(e) => handleShapeClick(e, draw.id, layer.id)"
                        @dragmove="(e) => shareDrawingNode(e, draw)"
                        @transform="(e) => shareDrawingNode(e, draw)"
                        @transformend="(e) => handleTransformEnd(e, draw)"
                        @dragend="(e) => handleTransformEnd(e, draw)"
                    />
                </template>
            </v-layer>

            <!-- Warstwa Mgły Wojny -->
            <v-layer
                v-if="fogEnabled && (!hasDrawingPermission || !gmFogVisible)"
                ref="fogLayerRef"
                :config="{ listening: false }"
            >
                <!-- Pełne pokrycie mgłą -->
                <v-rect
                    :config="{
                        x: -50000, y: -50000,
                        width: 100000, height: 100000,
                        fill: 'black',
                        listening: false
                    }"
                />
                <!-- Kształty mgły w kolejności tworzenia — reveal wycina dziury, hide zapełnia je z powrotem -->
                <v-rect
                    v-for="area in fogShapesOrdered"
                    :key="area.id"
                    :config="{
                        x: area.x,
                        y: area.y,
                        width: area.width * (area.scaleX ?? 1),
                        height: area.height * (area.scaleY ?? 1),
                        fill: 'rgba(0,0,0,1)',
                        globalCompositeOperation: area.type === 'fog' ? 'destination-out' : 'source-over',
                        listening: false
                    }"
                />
            </v-layer>

            <!-- Warstwa tokenów -->
            <v-layer
                :config="{ visible: tokenLayerVisible }"
                @dragmove="handleTokenLayerDragMove"
                @dragend="handleGroupDragEnd"
            >
                <v-group
                    v-for="token in visibleMapTokens"
                    :key="token.id"
                    :config="{
                        id: String(token.id),
                        x: token.x,
                        y: token.y,
                        scaleX: token.scale ?? 1,
                        scaleY: token.scale ?? 1,
                        draggable: hasDrawingPermission && !tokenLayerLocked && activeLayerId === 'tokens'
                    }"
                    @transform="(e: any) => shareTokenNode(e, token)"
                    @transformend="(e: any) => handleTokenTransformEnd(e, token)"
                >
                    <v-circle v-if="selectedIds.includes(token.id)" :config="{
                        radius: 55,
                        fill: '#d4af37',
                        opacity: 0.4
                    }" />
                    <v-image v-if="loadedImages[token.id]" :config="{
                        image: loadedImages[token.id],
                        width: 100,
                        height: 100,
                        x: -50,
                        y: -50,
                        clipFunc: (ctx: CanvasRenderingContext2D) => {
                            ctx.arc(50, 50, 50, 0, Math.PI * 2, false);
                        }
                    }" />
                    <v-circle :config="{
                        radius: 50,
                        stroke: selectedIds.includes(token.id) ? '#00ff00' : (props.heroId === token.hero_id ? '#d4af37' : 'black'),
                        strokeWidth: selectedIds.includes(token.id) ? 5 : 3
                    }" />
                    <v-text :config="{
                        text: token.name,
                        fontSize: 12,
                        x: -50,
                        y: 60,
                        width: 100,
                        align: 'center',
                        fill: 'white',
                        fontStyle: 'bold',
                        shadowColor: 'black',
                        shadowBlur: 5
                    }" />
                    <!-- Znaczek karty postaci — tylko NPC z wypełnioną kartą, tylko dla MG -->
                    <v-text v-if="hasDrawingPermission && !token.hero_id && token.sheet" :config="{
                        text: '📋',
                        fontSize: 14,
                        x: 32,
                        y: -58,
                        listening: false
                    }" />
                    <!-- Żywotność NPC — stale widoczna, tylko dla MG -->
                    <template v-if="hasDrawingPermission && npcWounds(token)">
                        <v-rect :config="{
                            x: -30,
                            y: 36,
                            width: 60,
                            height: 18,
                            cornerRadius: 9,
                            fill: npcWounds(token)!.current > 0 ? '#7a1f16' : '#2b2a27',
                            stroke: '#e4d8b4',
                            strokeWidth: 1,
                            listening: false
                        }" />
                        <v-text :config="{
                            text: `❤ ${npcWounds(token)!.current}/${npcWounds(token)!.max}`,
                            x: -30,
                            y: 39,
                            width: 60,
                            align: 'center',
                            fontSize: 12,
                            fontStyle: 'bold',
                            fill: 'white',
                            listening: false
                        }" />
                    </template>
                </v-group>

                <v-rect v-if="selectionBox.visible" :config="{
                    x: selectionBox.x,
                    y: selectionBox.y,
                    width: selectionBox.width,
                    height: selectionBox.height,
                    fill: 'rgba(0, 161, 255, 0.3)',
                    stroke: '#00a1ff',
                    strokeWidth: 1
                }" />
            </v-layer>

            <!-- Warstwa UI: transformer + selection box + pingi (zawsze na wierzchu) -->
            <v-layer>
                <v-transformer
                    ref="transformerNode"
                    :config="transformerConfig"
                />
                <!-- Selection box dla rysunków -->
                <v-rect v-if="drawingSelectionBox.visible" :config="{
                    x: drawingSelectionBox.x,
                    y: drawingSelectionBox.y,
                    width: drawingSelectionBox.width,
                    height: drawingSelectionBox.height,
                    fill: 'rgba(0, 161, 255, 0.15)',
                    stroke: '#00a1ff',
                    strokeWidth: 1,
                    dash: [6, 3]
                }" />
                <!-- Obrys gumki pod kursorem -->
                <v-circle v-if="activeTool === 'eraser' && eraserCursor" :config="{
                    x: eraserCursor.x,
                    y: eraserCursor.y,
                    radius: eraserSize / 2 / stageScale,
                    fill: 'rgba(255, 255, 255, 0.2)',
                    stroke: 'white',
                    strokeWidth: 1 / stageScale,
                    listening: false
                }" />
                <PingItem
                    v-for="ping in pings"
                    :key="ping.id"
                    :x="ping.x"
                    :y="ping.y"
                    :color="ping.color"
                />
            </v-layer>
        </v-stage>
        </div>
    </div>

    <!-- Karta postaci NPC (GM) -->
    <NpcSheetPopup
        v-if="selectedNpcToken && hasDrawingPermission && !isMobile"
        :key="selectedNpcToken.id"
        :token="selectedNpcToken"
        :can-roll="true"
        @message="addMessage"
        @close="selectedNpcToken = null"
    />

    <HeroProxyPopup
        v-if="selectedHeroToken && !isMobile"
        :token="selectedHeroToken"
        :is-gm="Boolean(hasDrawingPermission)"
        @close="selectedHeroToken = null"
    />

    <!-- Tracker walki -->
    <CombatTracker
        v-if="!isMobile"
        :map-tokens="mapTokens"
        :hero-id="props.heroId"
        :has-drawing-permission="props.hasDrawingPermission"
        :board-open="showCombatBoard"
        :campaign-id="props.campaignId"
        @toggle-board="onToggleBoard"
    />
</template>

<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { useToast } from 'vue-toast-notification';
import { emitter } from '../../../emitter';
import axios from 'axios';
import {Token} from "@/types/Token";
import {DrawingData, DrawingLayerId} from "@/types/DrawingData";
import {Message} from "@/types/Message";
import PingItem from '../../components/session/PingItem.vue';
import NpcSheetPopup from '../../components/session/NpcSheetPopup.vue';
import NpcWoundsCounter from '../../components/session/NpcWoundsCounter.vue';
import { npcWounds } from '../../components/session/npcWounds';
import HeroProxyPopup from '../../components/session/HeroProxyPopup.vue';
import CombatTracker from '../../components/session/CombatTracker.vue';
import CombatBoard from '../../components/session/CombatBoard.vue';
import FloatingPanel from '../../components/session/FloatingPanel.vue';
import MessageThread from '../../components/session/MessageThread.vue';
import RollPicker from '../../components/session/RollPicker.vue';
import PrivateChatPanel from '../../components/session/PrivateChatPanel.vue';
import SpendFatePoint from '../../components/SpendFatePoint.vue';
import { useHeroSkills, type SpellRollOptions } from '../../../composables/useHeroSkills';
import { isUnsavedId, useBoardLive } from '../../../composables/useBoardLive';
import { eraseFromDrawing } from '../../../utils/eraser';
import { splitStroke } from '../../../utils/stroke';
import { playDiceSound } from '../../../utils/sound';
import { useHeroNotifications } from '../../../composables/useHeroNotifications';
import { parseSkillTest } from '../../../utils/chatMessageParsers';
import { getApiErrorMessage } from '../../../utils/apiError';
import { isPointRevealed } from '../../../utils/fog';

const props = defineProps<{
    userId: number,
    heroId: number,
    // Stan z chwili wejścia na stronę — dalej aktualizowany na żywo (nowy punkt od MG, wydanie).
    initialFortunePoints: number,
    hasDrawingPermission: boolean,
    isGm: boolean,
    campaignId: number,
}>();

interface MoveTokenEvent {
    id: number;
    x: number;
    y: number;
}
interface DrawingEditEvent {
    drawingId: number;
    data: DrawingData
}

interface PingData {
    id?: number
    x: number,
    y: number,
    color?: string,
}

interface Asset {
    id: number;
    name: string;
    type: 'map' | 'token' | 'image';
    file_url: string;
}

interface MapLayer {
    id: DrawingLayerId;
    name: string;
    color: string;
    visible: boolean;
    locked: boolean;
}

// Nazwy kanałów realtime — subskrybowane w onMounted, opuszczane w onUnmounted.
// Zawężone do bieżącej kampanii, żeby dwie kampanie nie widziały swoich zdarzeń.
const REALTIME_CHANNELS = computed(() => [
    `token-move.${props.campaignId}`,
    `drawings.${props.campaignId}`,
    ...(props.isGm ? [`drawings-gm.${props.campaignId}`] : []),
    `session-chat.${props.campaignId}`,
    `combat.${props.campaignId}`,
    ...(props.heroId ? [`hero.${props.heroId}`] : []),
]);

const toast = useToast();
const fortunePoints = ref(props.initialFortunePoints);
const onLuckSpent = () => { fortunePoints.value = Math.max(0, fortunePoints.value - 1); };

const subscribeRealtime = (): void => {
    live.listen();

    // `subscribed` odpala się też po każdym wznowieniu połączenia. Zdarzeń z przerwy Reverb
    // nie powtarza, więc pobieramy stan od nowa.
    window.Echo.private(`token-move.${props.campaignId}`)
        .subscribed(() => {
            fetchTokens().catch((e: unknown) => console.error('Błąd pobierania tokenów', e));
        })
        .listen('.move', (e: MoveTokenEvent) => {
            moveToken(e.id, e.x, e.y);
        })
        .listen('.batch-move', (e: { tokens: MoveTokenEvent[] }) => {
            e.tokens.forEach(token => {
                moveToken(token.id, token.x, token.y);
            });
        })
        .listen('.token-placed', (e: { id: number; x: number; y: number }) => {
            const token = tokens.value.find(t => t.id === e.id);
            if (token) { token.x = e.x; token.y = e.y; token.on_map = true; }
        })
        .listen('.token-removed-from-map', (e: { id: number }) => {
            const token = tokens.value.find(t => t.id === e.id);
            if (token) { token.on_map = false; }
        })
        .listen('.scale', (e: { id: number; scale: number }) => {
            const token = tokens.value.find(t => t.id === e.id);
            if (token) { token.scale = e.scale; }
        });

    // Nowe i zmienione rysunki z warstwy MG przychodzą osobnym kanałem, dostępnym tylko dla MG
    const onDrawingUpdate = (e: DrawingEditEvent): void => {
        const drawing = drawings.value.find(d => d.id === e.drawingId);
        if (drawing) {
            Object.assign(drawing, e.data);
        }
    };
    const onDrawingCreate = (e: { id: number; type: string; data: DrawingData; layer: DrawingLayerId }): void => {
        // Ignoruj echo własnych rysunków (broadcast leci ->toOthers, ale na wszelki wypadek)
        if (drawings.value.some(d => d.id === e.id)) return;
        const drawing: DrawingData = { ...e.data, id: e.id, type: e.type, layer: e.layer === 'gm' ? 'gm' : 'map' };
        drawings.value.push(drawing);
        loadDrawingImage(drawing);
    };

    if (props.isGm) {
        window.Echo.private(`drawings-gm.${props.campaignId}`)
            .listen('.drawing-update', onDrawingUpdate)
            .listen('.drawing-create', onDrawingCreate);
    }

    window.Echo.private(`drawings.${props.campaignId}`)
        .subscribed(() => {
            fetchDrawings().catch((e: unknown) => console.error('Błąd pobierania rysunków', e));
        })
        .listen('.drawing-update', onDrawingUpdate)
        .listen('.drawing-create', onDrawingCreate)
        .listen('.drawing-delete', (e: { drawingId: number }) => {
            drawings.value = drawings.value.filter(d => d.id !== e.drawingId);
            pruneDrawingImages([e.drawingId]);
        })
        .listen('.drawing-layer-changed', (e: { drawingId: number; layer: DrawingLayerId }) => {
            const drawing = drawings.value.find(d => d.id === e.drawingId);
            if (e.layer === 'gm' && !props.isGm) {
                // Rysunek został schowany przed graczami
                drawings.value = drawings.value.filter(d => d.id !== e.drawingId);
                pruneDrawingImages([e.drawingId]);
            } else if (drawing) {
                drawing.layer = e.layer;
            } else {
                // Rysunek odsłonięty z warstwy MG — nie mamy go jeszcze u siebie
                fetchDrawings().catch((err: unknown) => console.error('Błąd pobierania rysunków', err));
            }
        })
        .listen('.ping', (e: { newPing: PingData }) => {
            createPing({
                id: Date.now(),
                x: e.newPing.x,
                y: e.newPing.y,
                color: e.newPing.color ?? '#00a1ff',
            });
        });

    window.Echo.private(`session-chat.${props.campaignId}`)
        .listen('.message-sent', (e: any) => {
            addMessage(e.message);
        });

    // Popupy od MG (PD, punkty szczęścia, zakupy) — gracz nie musi odświeżać strony.
    if (props.heroId) {
        useHeroNotifications(props.heroId, {
            onState: state => { fortunePoints.value = state.fortune_points; },
        });
    }
};

const moveToken = (tokenId: number, x: number, y: number) => {
    const token = tokens.value.find(t => t.id === tokenId);
    if (token) {
        token.x = x;
        token.y = y;
    }
}

const showCombatBoard = ref(false);
const tokens = ref<Token[]>([]);
const loadedImages = ref<Record<number, HTMLImageElement>>({});
const activeTool = ref<'select' | 'pen' | 'rect' | 'circle' | 'select-draw' | 'eraser' | 'ping' | 'fog'>('select');
const drawings = ref<DrawingData[]>([]);
const isDrawing = ref(false);
// Id kształtu aktualnie rysowanego lokalnie — nie polegamy na "ostatnim w tablicy",
// bo broadcast z innego klienta może w międzyczasie dopchnąć swój kształt na koniec.
const drawingInProgressId = ref<number | null>(null);
// Tymczasowe id do czasu odpowiedzi serwera. Sam Date.now() powtarza się w obrębie milisekundy
// (włączenie mgły i pierwszy obszar powstają w jednym zdarzeniu), stąd wymuszone rosnące wartości.
let lastTempId = 0;
const nextTempId = (): number => (lastTempId = Math.max(Date.now(), lastTempId + 1));
const selectedShapeId = ref<number | null>(null);
const selectedDrawingIds = ref<number[]>([]);
const drawingSelectionBox = ref({ x: 0, y: 0, width: 0, height: 0, visible: false });
const assets = ref<Asset[]>([]);
// Domyślne pozycje paneli — przy krawędziach, staggerowane pionowo (header ~36px)
const W = window.innerWidth;
const H = window.innerHeight;
const panelDefaults = {
    // Czat: prawy dolny róg, rozwinięty
    chat:     { pos: { x: W - 360, y: H - 450 }, size: { w: 350, h: 440 } },
    // Schowek assetów: prawy górny, poniżej walki (walka ~36px + 10px odstęp)
    stash:    { pos: { x: W - 370, y: 56 },       size: { w: 360, h: 300 } },
    // Schowek NPC: lewy górny, poniżej warstw (warstwy ~36px + 10px odstęp)
    npcStash: { pos: { x: 10, y: 56 },            size: { w: 280, h: 420 } },
};

const isUploadingAsset = ref(false);
const uploadAssetType = ref<Asset['type']>('image');
const npcSearch = ref('');
const selectedNpcToken  = ref<Token | null>(null);
const selectedHeroToken = ref<Token | null>(null);
const loadedDrawingImages = ref<Record<number, HTMLImageElement>>({});
const pingColor = ref('#00a1ff');
const pings = ref<any[]>([]);
const messages = ref<Message[]>([]);

// Wiadomość dodajemy zarówno od razu po odpowiedzi HTTP (żeby nadawca widział własną wiadomość
// natychmiast, nawet gdy broadcast WS akurat zawiedzie — np. Reverb offline), jak i z echa
// WebSocketa (żeby inni uczestnicy zobaczyli ją na żywo) — stąd zabezpieczenie przed duplikatem.
const addMessage = (message: Message) => {
    if (messages.value.some(m => m.id === message.id)) return;
    messages.value.push(message);
};
const newMessage = ref('');
const isRolling = ref(false);
const isRollingSkill = ref(false);
const isRollingDice = ref(false);

const { skills, isLoadingSkills, orderedHeroCharacteristics, ensureLoaded: ensureSkillsLoaded, weapons, isLoadingWeapons, loadWeapons, spellBook, loadSpells } = useHeroSkills();
loadSpells();

const mapTokens  = computed(() => tokens.value.filter(t => t.on_map));
const npcTokens  = computed(() => tokens.value.filter(t => !t.hero_id));
const npcMapFilter = ref<'all' | 'on' | 'off'>('all');

const filteredNpcTokens = computed(() => {
    const q = npcSearch.value.trim().toLowerCase();
    return npcTokens.value.filter(t =>
        (!q || t.name.toLowerCase().includes(q)) &&
        (npcMapFilter.value === 'all' || (npcMapFilter.value === 'on') === !!t.on_map)
    );
});

const drawingsByLayer = computed<Record<DrawingLayerId, DrawingData[]>>(() => {
    const result: Record<DrawingLayerId, DrawingData[]> = {
        map: [],
        gm: [],
    };
    drawings.value.forEach((d: DrawingData) => {
        if (d.type === 'fog' || d.type === 'fog_meta' || d.type === 'fog_hide') return;
        const layerId: DrawingLayerId = (d.layer === 'gm') ? 'gm' : 'map';
        result[layerId].push(d);
    });
    return result;
});

const fogEnabled = computed(() => drawings.value.some(d => d.type === 'fog_meta'));
const fogShapes = computed(() => drawings.value.filter(d => d.type === 'fog' || d.type === 'fog_hide'));
const fogShapesOrdered = computed(() =>
    fogShapes.value.slice().sort((a, b) => a.id - b.id)
);

// Dopóki rysunki się nie wczytają, nie wiadomo, czy mgła jest włączona.
const drawingsLoaded = ref(false);
// Gracz nie widzi żetonów, których środek leży pod mgłą. Własny bohater jest widoczny zawsze.
const visibleMapTokens = computed(() => {
    if (props.hasDrawingPermission) return mapTokens.value;
    return mapTokens.value.filter(t =>
        (t.hero_id != null && t.hero_id === props.heroId)
        || (drawingsLoaded.value && (!fogEnabled.value || isPointRevealed(fogShapesOrdered.value, t.x, t.y)))
    );
});

// Przezroczystość mgły dla MG ustawiamy na całym canvasie warstwy. Opacity Konvy działa osobno
// na każdy kształt, więc odkryte obszary zostawały przyciemnione.
const fogLayerRef = ref();
watch(fogLayerRef, (layer) => {
    if (!layer || !props.hasDrawingPermission) return;
    layer.getNode().getNativeCanvasElement().style.opacity = '0.6';
}, { flush: 'post' });

const colors = [
    { name: 'Niebieski', value: '#00a1ff' },
    { name: 'Czerwony', value: '#ff4d4d' },
    { name: 'Zielony', value: '#2ecc71' },
    { name: 'Złoty', value: '#d4af37' }
];

const transformerNode = ref();
const stageRef = ref();
const selectedTokenIds = ref<number[]>([]);

const transformerConfig = computed(() => ({
    visible: props.hasDrawingPermission &&
             activeTool.value === 'select-draw' &&
             (selectedDrawingIds.value.length === 1 || selectedTokenIds.value.length > 0),
    keepRatio: selectedTokenIds.value.length > 0,
    enabledAnchors: ['top-center', 'top-left', 'middle-left', 'bottom-left', 'bottom-center', 'bottom-right', 'middle-right', 'top-right'],
}));
const mapLayers = ref<MapLayer[]>([
    { id: 'map', name: '🗺 Mapa', color: '#2e7d32', visible: true, locked: false },
    { id: 'gm', name: '👁 Warstwa MG', color: '#8e24aa', visible: true, locked: false },
]);
const activeLayerId = ref<DrawingLayerId | 'tokens'>('map');
const tokenLayerVisible = ref(true);
const tokenLayerLocked = ref(false);

// Po zapisie podmienia tymczasowe id na serwerowe. Zwraca false, gdy kształt w międzyczasie usunięto.
const adoptSavedId = (tempId: number, savedId: number): boolean => {
    const local = drawings.value.find(d => d.id === tempId);
    if (!local) return false;
    // Ponowne pobranie stanu mogło już przynieść zapisaną kopię
    if (drawings.value.some(d => d.id === savedId)) {
        drawings.value = drawings.value.filter(d => d.id !== tempId);
    } else {
        local.id = savedId;
    }
    return true;
};

const fetchDrawings = async () => {
    const { data } = await axios.get('/session/drawings');
    // Kształty jeszcze niezapisane na serwerze przetrwają ponowne pobranie; cudze podglądy znikają
    const unsaved = drawings.value.filter(d => isUnsavedId(d.id));
    drawings.value = data.map((d: any): DrawingData => ({
        ...d.data,
        // id i layer muszą być PO spreadzie, żeby nie zostały nadpisane przez d.data
        id: d.id,
        type: d.type,
        layer: (d.layer === 'gm' ? 'gm' : 'map') as DrawingLayerId,
    }));
    drawings.value.push(...unsaved);
    drawings.value.forEach(loadDrawingImage);
    drawingsLoaded.value = true;
};

const fetchTokens = async () => {
    const response = await axios.get('/session/tokens');
    tokens.value = response.data;

    tokens.value.forEach(token => {
        loadImage(token);
    });
};

const fetchMessages = async () => {
    const { data } = await axios.get('/session/chat');
    messages.value = data;
};

const loadDrawingImage = (drawing: DrawingData): void => {
    if (drawing.type !== 'image' || !drawing.src || loadedDrawingImages.value[drawing.id]) return;
    const img = new window.Image();
    img.src = drawing.src;
    img.onload = () => { loadedDrawingImages.value[drawing.id] = img; };
};

const live = useBoardLive({
    channelName: `drawings.${props.campaignId}`,
    gmChannelName: props.isGm ? `drawings-gm.${props.campaignId}` : null,
    tokens,
    drawings,
    reloadDrawings: fetchDrawings,
});

// Węzły Konvy czytamy w chwili wysyłki — w trakcie przeciągania nie ruszamy lokalnego stanu
const shareDrawingNode = (e: any, draw: DrawingData): void => {
    const node = e.target;
    live.shareDrawing(draw, () => ({
        id: draw.id,
        x: node.x(),
        y: node.y(),
        scaleX: node.scaleX(),
        scaleY: node.scaleY(),
        rotation: node.rotation(),
    }));
};

const shareTokenNode = (e: any, token: Token): void => {
    const node = e.target;
    live.shareToken(token.id, () => ({ id: token.id, x: node.x(), y: node.y(), scale: node.scaleX() }));
};

// Zwolnij zbuforowane bitmapy usuniętych rysunków (inaczej rosną w długiej sesji)
const pruneDrawingImages = (removedIds: number[]): void => {
    removedIds.forEach(id => { delete loadedDrawingImages.value[id]; });
};

const fetchAssets = async (): Promise<void> => {
    const { data } = await axios.get<Asset[]>('/session/assets');
    assets.value = data;
};

const uploadAsset = async (e: Event): Promise<void> => {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    isUploadingAsset.value = true;
    try {
        const form = new FormData();
        form.append('file', file);
        form.append('type', uploadAssetType.value);
        form.append('name', file.name.replace(/\.[^/.]+$/, ''));
        const { data } = await axios.post<Asset>('/panel/assets/upload', form, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        assets.value.unshift(data);
    } catch (error: unknown) {
        console.error('Błąd uploadu pliku', error);
    } finally {
        isUploadingAsset.value = false;
        input.value = '';
    }
};

const deleteAsset = async (asset: Asset): Promise<void> => {
    try {
        await axios.delete(`/panel/assets/${asset.id}`);
        assets.value = assets.value.filter(a => a.id !== asset.id);
    } catch (error: unknown) {
        console.error('Błąd usuwania assetu', error);
    }
};

const onNpcTokenDragStart = (e: DragEvent, token: Token): void => {
    e.dataTransfer?.setData('application/npc-token', JSON.stringify({ id: token.id }));
};

const placeNpcToken = async (tokenId: number, x: number, y: number): Promise<void> => {
    const token = tokens.value.find(t => t.id === tokenId);
    if (!token) return;
    token.x = x;
    token.y = y;
    token.on_map = true;
    loadImage(token);
    try {
        await axios.patch(`/session/tokens/${tokenId}/place`, { x, y });
    } catch (error: unknown) {
        console.error('Błąd umieszczania tokenu NPC', error);
        token.on_map = false;
    }
};

const duplicateNpcToken = async (token: Token): Promise<void> => {
    try {
        const { data } = await axios.post<Token>(`/session/tokens/${token.id}/duplicate`);
        tokens.value.push(data);
    } catch (error: unknown) {
        console.error('Błąd duplikowania tokenu NPC', error);
    }
};

const removeNpcTokenFromMap = async (token: Token): Promise<void> => {
    token.on_map = false;
    try {
        await axios.patch(`/session/tokens/${token.id}/remove-from-map`);
    } catch (error: unknown) {
        console.error('Błąd usuwania tokenu z mapy', error);
        token.on_map = true;
    }
};

const selectedRemovableTokens = computed(() =>
    tokens.value.filter(t => selectedTokenIds.value.includes(t.id) && t.hero_id == null && t.on_map)
);

const bulkRemoveSelectedTokens = async (): Promise<void> => {
    const toRemove = [...selectedRemovableTokens.value];
    if (toRemove.length === 0) return;
    selectedTokenIds.value = selectedTokenIds.value.filter(id => !toRemove.some(t => t.id === id));
    transformerNode.value?.getNode().nodes([]);
    await Promise.all(toRemove.map(removeNpcTokenFromMap));
};

const onAssetDragStart = (e: DragEvent, asset: Asset): void => {
    e.dataTransfer?.setData('application/asset', JSON.stringify({ id: asset.id, url: asset.file_url, type: asset.type, name: asset.name }));
};

const onCanvasDragOver = (e: DragEvent): void => { e.preventDefault(); };

const onCanvasDrop = async (e: DragEvent): Promise<void> => {
    e.preventDefault();

    // Upuszczenie tokenu NPC ze schowka
    const npcRaw = e.dataTransfer?.getData('application/npc-token');
    if (npcRaw) {
        const { id } = JSON.parse(npcRaw) as { id: number };
        const stage = stageRef.value?.getNode();
        if (!stage) return;
        const stageBox = stage.container().getBoundingClientRect();
        const dropX = (e.clientX - stageBox.left  - stagePos.value.x) / stageScale.value;
        const dropY = (e.clientY - stageBox.top   - stagePos.value.y) / stageScale.value;
        await placeNpcToken(id, Math.round(dropX), Math.round(dropY));
        return;
    }

    const raw = e.dataTransfer?.getData('application/asset');
    if (!raw) return;

    const { url, type, name } = JSON.parse(raw) as { id: number; url: string; type: Asset['type']; name: string };
    const stage = stageRef.value?.getNode();
    if (!stage) return;

    const stageBox = stage.container().getBoundingClientRect();
    const screenX  = e.clientX - stageBox.left;
    const screenY  = e.clientY - stageBox.top;
    const dropX    = (screenX - stagePos.value.x) / stageScale.value;
    const dropY    = (screenY - stagePos.value.y) / stageScale.value;

    const img = new window.Image();
    img.src = url;
    await new Promise<void>(resolve => { img.onload = () => resolve(); });

    const defaultWidth = type === 'map' ? 800 : type === 'token' ? 100 : 300;
    const scale = defaultWidth / img.naturalWidth;
    const w = Math.round(img.naturalWidth * scale);
    const h = Math.round(img.naturalHeight * scale);

    const layerId: DrawingLayerId = activeLayerId.value === 'tokens' ? 'map' : activeLayerId.value;
    const shapeData = {
        src: url,
        label: name,
        x: Math.round(dropX - w / 2),
        y: Math.round(dropY - h / 2),
        width: w,
        height: h,
        points: [] as number[],
        strokeWidth: 0,
        scaleX: 1,
        scaleY: 1,
        rotation: 0,
    };

    try {
        const { data } = await axios.post<{ id: number }>('/session/drawings/store', {
            type: 'image',
            layer: layerId,
            data: shapeData,
        });
        const drawing: DrawingData = { ...shapeData, id: data.id, type: 'image', layer: layerId };
        drawings.value.push(drawing);
        loadedDrawingImages.value[data.id] = img;
        // Po upuszczeniu: aktywuj właściwą warstwę i narzędzie edycji,
        // żeby można od razu klikać i przesuwać wstawiony obraz
        activeLayerId.value = layerId;
        activeTool.value = 'select-draw';
    } catch (error: unknown) {
        console.error('Błąd zapisu obrazu na mapie', error);
    }
};

const handleShapeClick = (e: any, shapeId: number, layerId: DrawingLayerId) => {
    const layer = mapLayers.value.find(l => l.id === layerId);

    // Logika EDYCJI / ZAZNACZANIA
    if (activeTool.value === 'select-draw') {
        // Kliknięcie zaznacza rysunek niezależnie od aktywnej warstwy.
        // Automatycznie przełącz aktywną warstwę na tę, do której należy rysunek,
        // żeby drag i transformer działały poprawnie.
        if (layer && layer.locked) return;
        if (layer && activeLayerId.value !== layer.id) {
            activeLayerId.value = layer.id;
        }

        if (e.evt?.shiftKey) {
            // Shift+klik — toggle w multi-selekcji
            if (selectedDrawingIds.value.includes(shapeId)) {
                selectedDrawingIds.value = selectedDrawingIds.value.filter(id => id !== shapeId);
            } else {
                selectedDrawingIds.value.push(shapeId);
            }
            // Przy multi-selekcji chowamy transformer
            selectedShapeId.value = null;
            if (transformerNode.value) {
                transformerNode.value.getNode().nodes([]);
            }
        } else {
            // Zwykły klik — singleselect + transformer
            selectedDrawingIds.value = [shapeId];
            selectedShapeId.value = shapeId;
            transformerNode.value.getNode().nodes([e.target]);
            transformerNode.value.getNode().getLayer().batchDraw();
        }
    }
};

// --- GUMKA ---
// Linie i prostokąty wycinamy pod kursorem w trakcie przeciągania, a zapis na serwer robimy raz,
// po puszczeniu przycisku. Obrazy (mapy, assety) usuwa tylko pojedyncze kliknięcie — inaczej
// ścieranie rysunków po mapie kasowałoby samą mapę.
const eraserSizes = [
    { label: 'S', value: 12 },
    { label: 'M', value: 28 },
    { label: 'L', value: 60 },
];
const eraserSize = ref(28); // średnica w pikselach ekranu, niezależna od zoomu
const eraserCursor = ref<{ x: number; y: number } | null>(null);
let eraserLastPos: { x: number; y: number } | null = null;
let erasedIds: number[] = [];
let lastTempPieceId = 0;

const eraseBetween = (from: { x: number; y: number }, to: { x: number; y: number }): void => {
    const radius = eraserSize.value / 2 / stageScale.value;
    const openLayers = mapLayers.value.filter(l => l.visible && !l.locked).map(l => l.id);
    let changed = false;

    const next = drawings.value.flatMap(draw => {
        if (!openLayers.includes(draw.layer)) return [draw];
        const pieces = eraseFromDrawing(draw, from, to, radius);
        if (pieces === null) return [draw];

        changed = true;
        // Ujemne id = kawałek jeszcze niezapisany na serwerze
        if (draw.id > 0) erasedIds.push(draw.id);
        return pieces.map(piece => ({ ...piece, id: --lastTempPieceId }));
    });

    if (changed) drawings.value = next;
    live.shareErase(from, to, radius, openLayers);
};

const startErasing = (e: any): void => {
    const pos = e.target.getStage().getRelativePointerPosition();
    selectedShapeId.value = null;
    selectedDrawingIds.value = [];
    transformerNode.value?.getNode().nodes([]);
    eraserLastPos = pos;
    eraseBetween(pos, pos);
};

const moveEraser = (e: any): void => {
    const pos = e.target.getStage().getRelativePointerPosition();
    eraserCursor.value = pos;
    if (!eraserLastPos) return;
    eraseBetween(eraserLastPos, pos);
    eraserLastPos = pos;
};

const finishErasing = async (): Promise<void> => {
    if (!eraserLastPos) return;
    eraserLastPos = null;

    const removed = erasedIds;
    erasedIds = [];
    const pieces = drawings.value.filter(d => d.id < 0);
    live.flush();

    try {
        // Najpierw zapisujemy to, co zostało, dopiero potem usuwamy oryginały — błąd nic nie skasuje
        await Promise.all(pieces.map(async piece => {
            const tempId = piece.id;
            const { id: _id, layer, type, ...shapeData } = piece;
            const { data } = await axios.post<{ id: number }>('/session/drawings/store', { type, layer, data: shapeData });
            if (!adoptSavedId(tempId, data.id)) {
                // Kawałek został wytarty, zanim serwer zdążył go zapisać
                await axios.delete(`/session/drawings/${data.id}`);
            }
        }));
        await Promise.all(removed.map(id => axios.delete(`/session/drawings/${id}`)));
        live.finishErase(false);
    } catch (error: unknown) {
        console.error('Błąd zapisu po wymazywaniu', error);
        live.finishErase(true);
        await fetchDrawings();
    }
};

const eraseClickedImage = (shapeId: number): void => {
    const image = drawings.value.find(d => d.id === shapeId && d.type === 'image');
    const layer = mapLayers.value.find(l => l.id === image?.layer);
    if (!image || layer?.locked) return;

    drawings.value = drawings.value.filter(d => d.id !== shapeId);
    pruneDrawingImages([shapeId]);
    axios.delete(`/session/drawings/${shapeId}`).catch((error: unknown) => {
        console.error('Błąd usuwania rysunku', error);
    });
};

// --- CZYSZCZENIE RYSUNKÓW ---
// Obrazy (mapy, assety) i mgła zostają, tak samo jak zawartość zablokowanych i ukrytych warstw
const clearableDrawings = computed(() => {
    const openLayers = mapLayers.value.filter(l => l.visible && !l.locked).map(l => l.id);
    return drawings.value.filter(d => ['pen', 'rect', 'circle'].includes(d.type) && openLayers.includes(d.layer));
});

const clearAllDrawings = async (): Promise<void> => {
    const result = await window.customSwal.fire({
        title: 'Usunąć wszystkie rysunki?',
        text: 'Znikną linie i prostokąty ze wszystkich odblokowanych, widocznych warstw. Tego nie da się cofnąć.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Usuń',
        cancelButtonText: 'Anuluj',
    });
    if (!result.isConfirmed) return;

    const ids = clearableDrawings.value.map(d => d.id);
    clearDrawingSelection();
    drawings.value = drawings.value.filter(d => !ids.includes(d.id));

    try {
        await Promise.all(ids.map(id => axios.delete(`/session/drawings/${id}`)));
    } catch (error: unknown) {
        console.error('Błąd usuwania rysunków', error);
        await fetchDrawings();
    }
};

const setActiveLayer = (layerId: DrawingLayerId | 'tokens'): void => {
    activeLayerId.value = layerId;
    selectedShapeId.value = null;
    selectedDrawingIds.value = [];
    if (transformerNode.value) {
        transformerNode.value.getNode().nodes([]);
    }
};

const moveSelectedDrawingToLayer = async (targetLayerId: DrawingLayerId): Promise<void> => {
    if (selectedShapeId.value === null) return;
    const drawingId = selectedShapeId.value;
    try {
        await axios.patch(`/session/drawings/${drawingId}/layer`, { layer: targetLayerId });
        const drawing = drawings.value.find(d => d.id === drawingId);
        if (drawing) {
            drawing.layer = targetLayerId;
        }
    } catch (error: unknown) {
        console.error('Błąd przenoszenia rysunku do warstwy', error);
    }
};

const clearDrawingSelection = (): void => {
    selectedDrawingIds.value = [];
    selectedShapeId.value = null;
    selectedTokenIds.value = [];
    if (transformerNode.value) {
        transformerNode.value.getNode().nodes([]);
    }
};

const handleDrawingSelectionStart = (e: any): void => {
    const pos = e.target.getStage().getRelativePointerPosition();
    drawingSelectionBox.value = { x: pos.x, y: pos.y, width: 0, height: 0, visible: true };
};

const handleDrawingSelectionMove = (e: any): void => {
    if (!drawingSelectionBox.value.visible) return;
    const pos = e.target.getStage().getRelativePointerPosition();
    drawingSelectionBox.value.width = pos.x - drawingSelectionBox.value.x;
    drawingSelectionBox.value.height = pos.y - drawingSelectionBox.value.y;
};

const handleDrawingSelectionEnd = (): void => {
    if (!drawingSelectionBox.value.visible) return;

    const box = drawingSelectionBox.value;
    const x1 = Math.min(box.x, box.x + box.width);
    const x2 = Math.max(box.x, box.x + box.width);
    const y1 = Math.min(box.y, box.y + box.height);
    const y2 = Math.max(box.y, box.y + box.height);

    const activeLayer = activeLayerId.value;
    const layerDrawings = activeLayer === 'tokens'
        ? drawings.value
        : drawings.value.filter(d => d.layer === activeLayer);

    const selected = layerDrawings.filter(d => {
        if (d.type === 'rect' || d.type === 'image') {
            const dx = (d.scaleX ?? 1) * d.width;
            const dy = (d.scaleY ?? 1) * d.height;
            return d.x < x2 && d.x + dx > x1 && d.y < y2 && d.y + dy > y1;
        }
        if (d.type === 'pen') {
            const pts = d.points ?? [];
            return pts.some((_, i) =>
                i % 2 === 0 &&
                pts[i] >= x1 && pts[i] <= x2 &&
                pts[i + 1] >= y1 && pts[i + 1] <= y2
            );
        }
        return false;
    });

    selectedDrawingIds.value = selected.map(d => d.id);
    drawingSelectionBox.value.visible = false;
};

const bulkDeleteSelectedDrawings = async (): Promise<void> => {
    if (selectedDrawingIds.value.length === 0) return;
    const idsToDelete = [...selectedDrawingIds.value];
    clearDrawingSelection();
    drawings.value = drawings.value.filter(d => !idsToDelete.includes(d.id));
    pruneDrawingImages(idsToDelete);
    await Promise.all(
        idsToDelete.map(id =>
            axios.delete(`/session/drawings/${id}`).catch((error: unknown) => {
                console.error('Błąd usuwania rysunku', error);
            })
        )
    );
};

const toggleFog = async (): Promise<void> => {
    if (fogEnabled.value) {
        const metaIds = drawings.value.filter(d => d.type === 'fog_meta').map(d => d.id);
        drawings.value = drawings.value.filter(d => d.type !== 'fog_meta');
        await Promise.all(metaIds.map(id =>
            axios.delete(`/session/drawings/${id}`).catch((e: unknown) => console.error('Błąd wyłączania mgły', e))
        ));
    } else {
        const tempId = nextTempId();
        drawings.value.push({
            id: tempId, type: 'fog_meta', layer: 'map' as DrawingLayerId,
            x: 0, y: 0, width: 0, height: 0, points: [], strokeWidth: 0, scaleX: 1, scaleY: 1, rotation: 0,
        });
        try {
            const { data } = await axios.post<{ id: number }>('/session/drawings/store', {
                type: 'fog_meta', layer: 'map',
                data: { x: 0, y: 0, width: 0, height: 0, points: [], strokeWidth: 0, scaleX: 1, scaleY: 1, rotation: 0 },
            });
            adoptSavedId(tempId, data.id);
        } catch (e: unknown) {
            drawings.value = drawings.value.filter(d => d.id !== tempId);
            console.error('Błąd włączania mgły', e);
        }
    }
};

const clearFogShapes = async (): Promise<void> => {
    const fogIds = drawings.value.filter(d => d.type === 'fog' || d.type === 'fog_hide').map(d => d.id);
    drawings.value = drawings.value.filter(d => d.type !== 'fog' && d.type !== 'fog_hide');
    await Promise.all(fogIds.map(id =>
        axios.delete(`/session/drawings/${id}`).catch((e: unknown) => console.error('Błąd czyszczenia mgły', e))
    ));
};

// Podczas przeciągania obrazu — podpis i zaznaczone rysunki podążają za kursorem
const handleImageDragMove = (e: any, draw: DrawingData): void => {
    const newX = e.target.x();
    const newY = e.target.y();
    const dx = newX - draw.x;
    const dy = newY - draw.y;

    // Przesuń wszystkie pozostałe zaznaczone rysunki o ten sam delta
    if (selectedDrawingIds.value.length > 1) {
        drawings.value.forEach(d => {
            if (selectedDrawingIds.value.includes(d.id) && d.id !== draw.id) {
                d.x += dx;
                d.y += dy;
            }
        });
    }

    draw.x = newX;
    draw.y = newY;

    const moved = selectedDrawingIds.value.length > 1
        ? drawings.value.filter(d => selectedDrawingIds.value.includes(d.id))
        : [draw];
    moved.forEach(d => live.shareDrawing(d, () => ({ id: d.id, x: d.x, y: d.y })));
};

// Po zakończeniu przeciągania — zapisz pozycje wszystkich przesuniętych rysunków
const handleImageDragEnd = async (e: any, draw: DrawingData): Promise<void> => {
    live.flush();
    draw.x = e.target.x();
    draw.y = e.target.y();

    if (selectedDrawingIds.value.length > 1) {
        const toSave = drawings.value.filter(d => selectedDrawingIds.value.includes(d.id));
        await Promise.all(
            toSave.map(d =>
                axios.patch(`/session/drawings/${d.id}`, { id: d.id, data: d })
                    .catch((error: unknown) => console.error('Błąd zapisu pozycji rysunku', error))
            )
        );
    } else {
        await handleTransformEnd(e, draw);
    }
};

// Po zakończeniu skalowania/przesuwania
const handleTransformEnd = async (e: any, draw: any) => {
    live.flush();
    const node = e.target;
    draw.x = node.x();
    draw.y = node.y();
    draw.scaleX = node.scaleX();
    draw.scaleY = node.scaleY();
    draw.rotation = node.rotation();

    const updatedData = {
        id: draw.id,
        data: draw,
    };

    await axios.patch(`/session/drawings/${node.id()}`, updatedData);
};

const handleTokenTransformEnd = async (e: any, token: Token): Promise<void> => {
    // Konva odpala transformend osobno dla każdego node'a dołączonego do transformera
    const node = e.target;
    token.x = node.x();
    token.y = node.y();
    token.scale = node.scaleX(); // keepRatio: true, więc scaleX === scaleY
    live.flush();
    try {
        await Promise.all([
            axios.patch(`/session/tokens/${token.id}/scale`, { scale: token.scale }),
            axios.patch(`/session/tokens/${token.id}/move`, { x: Math.round(token.x), y: Math.round(token.y) }),
        ]);
    } catch (err) {
        console.error('Błąd zapisu transformacji tokenu', err);
    }
};

const stageScale = ref(1);
const stagePos  = ref({ x: 0, y: 0 });
const stageSize = ref({ width: window.innerWidth, height: window.innerHeight });
// Poniżej tej szerokości cały edytor mapy (canvas, rysowanie, panele MG) jest
// niepraktyczny na dotyk — pokazujemy tylko czat sesji na pełnym ekranie.
const isMobile = computed(() => stageSize.value.width <= 768);
const isPanning = ref(false);
const lastPanPos = ref({ x: 0, y: 0 });
const gmFogVisible = ref(false);
const fogMode = ref<'reveal' | 'hide'>('reveal');

const stageConfig = computed(() => ({
    width:  stageSize.value.width,
    height: stageSize.value.height,
    scaleX: stageScale.value,
    scaleY: stageScale.value,
    x: stagePos.value.x,
    y: stagePos.value.y,
}));

const loadImage = (token: Token) => {
    if (!token.image) return;

    const img = new window.Image();
    img.src = token.image_url;
    img.onload = () => {
        loadedImages.value[token.id] = img;
    };
};

const updateSize = () => {
    stageSize.value.width  = window.innerWidth;
    stageSize.value.height = window.innerHeight;
};

const selectedIds = ref<number[]>([]);
const mouseDownPos = ref<{ x: number; y: number } | null>(null);
const mouseDownTarget = ref<any>(null);
const selectionBox = ref({
    x: 0,
    y: 0,
    width: 0,
    height: 0,
    visible: false
});

// Funkcja pomocnicza do sprawdzania, czy token jest wewnątrz prostokąta
const isInside = (token: Token, box: any) => {
    // Obliczamy granice prostokąta (obsługuje przeciąganie w każdą stronę)
    const x1 = Math.min(box.x, box.x + box.width);
    const x2 = Math.max(box.x, box.x + box.width);
    const y1 = Math.min(box.y, box.y + box.height);
    const y2 = Math.max(box.y, box.y + box.height);

    return token.x >= x1 && token.x <= x2 && token.y >= y1 && token.y <= y2;
};

const handleSelectionStart = (e: any) => {
    // Jeśli klikniemy w tło (pusty obszar)
    if (e.target === e.target.getStage()) {
        // Resetujemy zaznaczenie rysunku
        selectedShapeId.value = null;
        if (transformerNode.value) {
            transformerNode.value.getNode().nodes([]);
        }

        // Twoja stara logika zaznaczania prostokątem (tylko dla narzędzia select)
        if (activeTool.value === 'select') {
            const pos = e.target.getStage().getRelativePointerPosition();
            selectionBox.value = { x: pos.x, y: pos.y, width: 0, height: 0, visible: true };
            selectedIds.value = [];
        }
    }
};
const handleSelectionMove = (e: any) => {
    if (!selectionBox.value.visible) return;

    const pos = e.target.getStage().getRelativePointerPosition();
    selectionBox.value.width = pos.x - selectionBox.value.x;
    selectionBox.value.height = pos.y - selectionBox.value.y;
};

const handleSelectionEnd = () => {
    if (!selectionBox.value.visible) return;

    // Zaznaczamy tylko tokeny, które należą do gracza (zgodnie z Twoją logiką props.heroId)
    const newlySelected = tokens.value
        .filter(t => isInside(t, selectionBox.value) && t.hero_id === props.heroId)
        .map(t => t.id);

    selectedIds.value = newlySelected;
    selectionBox.value.visible = false;
};
const getTokenFromEvent = (e: any): Token | undefined => {
    let node = e.target;
    while (node && node.getType() !== 'Stage') {
        if (node.getType() === 'Group' && node.id()) {
            return tokens.value.find(t => t.id === parseInt(node.id()));
        }
        node = node.getParent();
    }
    return undefined;
};

const handleTokenLayerDragMove = (e: any): void => {
    const draggedToken = getTokenFromEvent(e);
    if (!draggedToken) return;

    if (!selectedIds.value.includes(draggedToken.id)) {
        selectedIds.value = [draggedToken.id];
        return;
    }

    const { x, y } = e.target.attrs;
    const dx = x - draggedToken.x;
    const dy = y - draggedToken.y;

    tokens.value.forEach(t => {
        if (selectedIds.value.includes(t.id) && t.id !== draggedToken.id) {
            t.x += dx;
            t.y += dy;
        }
    });

    draggedToken.x = x;
    draggedToken.y = y;

    tokens.value
        .filter(t => selectedIds.value.includes(t.id))
        .forEach(t => live.shareToken(t.id, () => ({ id: t.id, x: t.x, y: t.y })));
};

const handleGroupDragEnd = async () => {
    const movedTokens = tokens.value
        .filter(t => selectedIds.value.includes(t.id))
        .map(t => ({
            id: t.id,
            name: t.name,
            hero_id: t.hero_id,
            image: t.image,
            x: t.x,
            y: t.y
        }));

    if (movedTokens.length === 0) return;
    live.flush();

    try {
        await axios.patch('/session/tokens/bulk-move', {
            tokens: movedTokens
        });

        console.log(`Zaktualizowano grupę: ${movedTokens.length} tokenów.`);
    } catch (error) {
        console.error("Błąd zapisu grupowego:", error);
    }
};

const handleWheel = (e: any): void => {
    e.evt.preventDefault();
    const stage = stageRef.value?.getNode();
    if (!stage) return;
    const pointer = stage.getPointerPosition();
    if (!pointer) return;

    const scaleBy  = 1.12;
    const oldScale = stageScale.value;
    const newScale = e.evt.deltaY < 0 ? oldScale * scaleBy : oldScale / scaleBy;
    const clamped  = Math.max(0.1, Math.min(8, newScale));

    // Zoom wycentrowany na kursorze
    stagePos.value = {
        x: pointer.x - (pointer.x - stagePos.value.x) * (clamped / oldScale),
        y: pointer.y - (pointer.y - stagePos.value.y) * (clamped / oldScale),
    };
    stageScale.value = clamped;
};

const handleStageMouseDown = (e: any) => {
    // Zapamiętujemy pozycję i cel mousedown, żeby wykryć kliknięcie w mouseup
    mouseDownPos.value = { x: e.evt.clientX, y: e.evt.clientY };
    mouseDownTarget.value = e.target;

    // Środkowy przycisk myszy → pan
    if (e.evt.button === 1) {
        isPanning.value  = true;
        lastPanPos.value = { x: e.evt.clientX, y: e.evt.clientY };
        e.evt.preventDefault();
        // Anuluj drag Konvy — bez tego kliknięcie środkowym na draggable node (np. kafelek mapy)
        // uruchamia drag elementu zamiast pana sceny
        if (e.target !== e.target.getStage()) {
            e.target.stopDrag();
        }
        return;
    }
    // Gdyby przeglądarka zgubiła puszczenie przycisku (np. menu kontekstowe), domykamy poprzedni
    // kształt, zanim zaczniemy następny — inaczej jego podgląd zostałby u graczy
    finishDrawing();
    if (activeTool.value === 'eraser') {
        if (e.evt.button === 0) startErasing(e);
        return;
    }
    if (activeTool.value === 'select-draw') {
        // Klik w puste miejsce — wyczyść selekcję; box-select tylko dla warstw rysunków
        if (e.target === e.target.getStage()) {
            clearDrawingSelection();
            if (activeLayerId.value !== 'tokens') {
                handleDrawingSelectionStart(e);
            }
        }
        return;
    }
    if (activeTool.value === 'select') {
        handleSelectionStart(e);
        return;
    }

    if (activeTool.value === 'fog') {
        if (!fogEnabled.value) { toggleFog(); }
        const pos = e.target.getStage().getRelativePointerPosition();
        isDrawing.value = true;
        const tempId = nextTempId();
        drawingInProgressId.value = tempId;
        drawings.value.push({
            id: tempId,
            type: fogMode.value === 'reveal' ? 'fog' : 'fog_hide',
            layer: 'map' as DrawingLayerId,
            x: pos.x, y: pos.y, width: 0, height: 0,
            points: [], strokeWidth: 0, scaleX: 1, scaleY: 1, rotation: 0,
        });
        return;
    }

    const pos = e.target.getStage().getRelativePointerPosition();

    const drawingLayer: DrawingLayerId = activeLayerId.value === 'tokens' ? 'map' : activeLayerId.value;

    if (activeTool.value === 'pen') {
        isDrawing.value = true;
        const tempId = nextTempId();
        drawingInProgressId.value = tempId;
        drawings.value.push({
            id: tempId,
            type: 'pen',
            layer: drawingLayer,
            points: [pos.x, pos.y],
            x: 0,
            y: 0,
            width: 0,
            height: 0,
            stroke: '#ff0000',
            strokeWidth: 3,
            tension: 0.5,
            lineCap: 'round',
            lineJoin: 'round',
            scaleX: 1,
            scaleY: 1,
            rotation: 0,
        } as DrawingData);
    } else if (activeTool.value === 'rect') {
        isDrawing.value = true;
        const tempId = nextTempId();
        drawingInProgressId.value = tempId;
        drawings.value.push({
            id: tempId,
            type: 'rect',
            layer: drawingLayer,
            x: pos.x,
            y: pos.y,
            width: 0,
            height: 0,
            points: [],
            stroke: '#ff0000',
            strokeWidth: 2,
            scaleX: 1,
            scaleY: 1,
            rotation: 0,
        } as DrawingData);
    } else if (activeTool.value === 'ping') {
        const newPing = {
            id: Date.now(),
            x: pos.x,
            y: pos.y,
            color: pingColor.value
        };

        createPing(newPing);
        axios.post('/session/ping', newPing);
        return;
    }
};

const createPing = (pingData: any) => {
    pings.value.push(pingData);

    setTimeout(() => {
        pings.value = pings.value.filter(p => p.id !== pingData.id);
    }, 3000);
};
const handleStageMouseMove = (e: any) => {
    if (isPanning.value) {
        const dx = e.evt.clientX - lastPanPos.value.x;
        const dy = e.evt.clientY - lastPanPos.value.y;
        stagePos.value   = { x: stagePos.value.x + dx, y: stagePos.value.y + dy };
        lastPanPos.value = { x: e.evt.clientX, y: e.evt.clientY };
        return;
    }
    if (activeTool.value === 'eraser') {
        moveEraser(e);
        return;
    }
    if (activeTool.value === 'select-draw') {
        if (activeLayerId.value !== 'tokens') {
            handleDrawingSelectionMove(e);
        }
        return;
    }
    if (!isDrawing.value || activeTool.value === 'select') {
        handleSelectionMove(e);
        return;
    }

    const pos = e.target.getStage().getRelativePointerPosition();
    const lastShape = drawings.value.find(d => d.id === drawingInProgressId.value);
    if (!lastShape) return;

    if (activeTool.value === 'pen') {
        lastShape.points = lastShape.points.concat([pos.x, pos.y]);
    } else if (activeTool.value === 'rect' || activeTool.value === 'fog') {
        lastShape.width = pos.x - lastShape.x;
        lastShape.height = pos.y - lastShape.y;
    }
    live.shareShape(lastShape);
};

const sendMessage = async () => {
    if (newMessage.value.trim() === '') return;

    try {
        const { data } = await axios.post('/session/chat/send', {
            text: newMessage.value
        });
        addMessage(data.message);
        newMessage.value = '';
    } catch (error) {
        console.error("Błąd wysyłania wiadomości");
    }
};

const rollCharacteristic = async (characteristic: string, modifier: number, half: boolean) => {
    if (isRollingSkill.value) return;
    isRollingSkill.value = true;
    playDiceSound();
    try {
        const { data } = await axios.post('/session/chat/roll-characteristic', { characteristic, modifier, half });
        addMessage(data.message);
    } catch (e) {
        console.error('Błąd rzutu na cechę', e);
    } finally {
        isRollingSkill.value = false;
    }
};

const rollSkill = async (skillId: number, modifier: number, half: boolean, heroSkillId: number | null) => {
    if (isRollingSkill.value) return;
    isRollingSkill.value = true;
    playDiceSound();
    try {
        const { data } = await axios.post('/session/chat/roll-skill', { skill_id: skillId, modifier, half, hero_skill_id: heroSkillId });
        addMessage(data.message);
    } catch (e) {
        console.error('Błąd testu umiejętności', e);
    } finally {
        isRollingSkill.value = false;
    }
};

// Punkt szczęścia po nieudanym rzucie — serwer w jednej transakcji wydaje punkt, powtarza ten sam test
// i zapisuje wynik w statystyce satysfakcji (udany rzut = „warto"), więc nie pytamy tu gracza o ocenę.
const isSpendingLuck = ref(false);
const spendLuckOnRoll = async (messageId: number) => {
    if (isSpendingLuck.value || isRollingSkill.value) return;
    isSpendingLuck.value = true;
    playDiceSound();
    try {
        const { data } = await axios.post('/session/chat/reroll-with-fortune-point', { message_id: messageId });
        addMessage(data.message);
        onLuckSpent();
        const result = parseSkillTest(data.message.text);
        if (result?.passed && !result.fumble) {
            toast.success('Sigmar Ci sprzyja!');
        } else {
            toast.warning('Sigmar tak chciał');
        }
    } catch (e: any) {
        // 400 = serwer twierdzi, że punktów już nie ma — licznik u nas był nieaktualny
        if (e.response?.status === 400) fortunePoints.value = 0;
        toast.error(getApiErrorMessage(e, 'Nie udało się wydać punktu szczęścia'));
    } finally {
        isSpendingLuck.value = false;
    }
};

const rollAttack = async (weaponId: number, conditionMet: boolean) => {
    if (isRollingDice.value) return;
    isRollingDice.value = true;
    playDiceSound();
    try {
        const { data } = await axios.post('/session/chat/roll-attack', { weapon_id: weaponId, condition_met: conditionMet });
        addMessage(data.message);
    } catch (e) {
        toast.error(getApiErrorMessage(e, 'Nie udało się rzucić na atak'));
    } finally {
        isRollingDice.value = false;
    }
};

const rollSpell = async (options: SpellRollOptions) => {
    if (isRollingDice.value) return;
    isRollingDice.value = true;
    playDiceSound();
    try {
        const { data } = await axios.post('/session/chat/roll-spell', options);
        addMessage(data.message);
    } catch (e) {
        toast.error(getApiErrorMessage(e, 'Nie udało się rzucić zaklęcia'));
    } finally {
        isRollingDice.value = false;
    }
};

const rollDice = async (count: number, sides: number) => {
    if (isRollingDice.value) return;
    isRollingDice.value = true;
    playDiceSound();
    try {
        const { data } = await axios.post('/session/chat/roll-dice', { count, sides });
        addMessage(data.message);
    } catch (e) {
        console.error('Błąd rzutu kośćmi', e);
    } finally {
        isRollingDice.value = false;
    }
};

const rollInitiative = async () => {
    if (isRolling.value) return;
    isRolling.value = true;
    playDiceSound();
    try {
        const { data } = await axios.post('/session/chat/roll-initiative');
        addMessage(data.message);
    } catch (error) {
        console.error('Błąd rzutu na inicjatywę');
    } finally {
        isRolling.value = false;
    }
};

// Zapisuje rysowany kształt. Wołane z planszy i z okna, więc drugie wywołanie nic nie robi.
const finishDrawing = async (): Promise<void> => {
    if (!isDrawing.value) return;
    isDrawing.value = false;
    const lastShape = drawings.value.find(d => d.id === drawingInProgressId.value);
    drawingInProgressId.value = null;
    if (!lastShape) return;
    const tempId = lastShape.id;
    // Pomijamy zbyt małe kształty (klik bez przeciągnięcia)
    if ((lastShape.type === 'fog' || lastShape.type === 'fog_hide') && Math.abs(lastShape.width) < 5 && Math.abs(lastShape.height) < 5) {
        drawings.value = drawings.value.filter(d => d.id !== tempId);
        live.finishShape(tempId);
        return;
    }
    live.flush();
    // Długą kreskę zapisujemy w częściach, żeby każda dotarła do graczy
    const parts = lastShape.type === 'pen'
        ? splitStroke(lastShape.points).map((points, i) => ({ ...lastShape, points, id: tempId + i }))
        : [{ ...lastShape }];
    drawings.value.splice(drawings.value.indexOf(lastShape), 1, ...parts);
    // Po kolei, żeby id (a więc i kolejność rysowania) zgadzały się z przebiegiem linii
    for (const part of parts) {
        const { id: partId, layer, type, ...shapeData } = part;
        try {
            const { data } = await axios.post<{ id: number }>('/session/drawings/store', { type, layer, data: shapeData });
            // Usunięty w trakcie zapisu (np. „Wyczyść”) — nie może zostać na serwerze
            if (!adoptSavedId(partId, data.id)) await axios.delete(`/session/drawings/${data.id}`);
        } catch (error: unknown) {
            console.error('Błąd zapisu rysunku', error);
            drawings.value = drawings.value.filter(d => d.id !== partId);
        }
    }
    live.finishShape(tempId);
};

const handleStageMouseUp = async (e: any) => {
    if (isPanning.value) {
        isPanning.value = false;
        mouseDownPos.value = null;
        return;
    }

    if (activeTool.value === 'eraser') {
        const down = mouseDownPos.value;
        const isClick = down && e?.evt && Math.hypot(e.evt.clientX - down.x, e.evt.clientY - down.y) < 5;
        // Klik w obraz usuwa go w całości, o ile gumka nie starła przy tym żadnej kreski
        if (isClick && erasedIds.length === 0 && mouseDownTarget.value?.getClassName() === 'Image') {
            eraseClickedImage(Number(mouseDownTarget.value.id()));
        }
        mouseDownPos.value = null;
        mouseDownTarget.value = null;
        await finishErasing();
        return;
    }

    // Wykrycie kliknięcia: mousedown i mouseup w tym samym miejscu (ruch < 5px)
    // Konva blokuje zdarzenie 'click' na węzłach draggable, dlatego wykrywamy sami
    if (
        mouseDownPos.value &&
        e?.evt &&
        Math.abs(e.evt.clientX - mouseDownPos.value.x) < 5 &&
        Math.abs(e.evt.clientY - mouseDownPos.value.y) < 5 &&
        mouseDownTarget.value &&
        mouseDownTarget.value !== mouseDownTarget.value.getStage()
    ) {
        // Szukamy tokenu w hierarchii Konvy
        let node = mouseDownTarget.value;
        let foundToken: Token | undefined;
        while (node && node.getType && node.getType() !== 'Stage') {
            if (node.getType() === 'Group' && node.id()) {
                foundToken = tokens.value.find(t => t.id === parseInt(node.id()));
                break;
            }
            node = node.getParent?.();
        }
        if (foundToken) {
            // W trybie edycji + warstwa tokenów: zaznacz token do transformera zamiast otwierać kartę
            if (activeTool.value === 'select-draw' && activeLayerId.value === 'tokens' && props.hasDrawingPermission) {
                const stage = stageRef.value?.getNode();
                const groupNode = stage?.findOne(`#${foundToken.id}`);
                if (groupNode && transformerNode.value) {
                    // Shift+klik — toggle w multi-selekcji
                    if (e?.evt?.shiftKey) {
                        const idx = selectedTokenIds.value.indexOf(foundToken.id);
                        if (idx >= 0) {
                            selectedTokenIds.value.splice(idx, 1);
                        } else {
                            selectedTokenIds.value.push(foundToken.id);
                        }
                    } else {
                        selectedTokenIds.value = [foundToken.id];
                    }
                    selectedDrawingIds.value = [];
                    selectedShapeId.value = null;
                    const groupNodes = selectedTokenIds.value
                        .map(id => stage?.findOne(`#${id}`))
                        .filter(Boolean);
                    transformerNode.value.getNode().nodes(groupNodes);
                    transformerNode.value.getNode().getLayer().batchDraw();
                }
            } else if (props.hasDrawingPermission) {
                // MG: widzi kartę każdego tokenu
                if (foundToken.hero_id == null) {
                    selectedNpcToken.value = foundToken;
                } else {
                    selectedHeroToken.value = foundToken;
                }
            } else if (foundToken.hero_id === props.heroId) {
                // Gracz: tylko własny żeton
                selectedHeroToken.value = foundToken;
            }
        }
    }
    mouseDownPos.value = null;
    mouseDownTarget.value = null;

    if (activeTool.value === 'select-draw') {
        if (activeLayerId.value !== 'tokens') {
            handleDrawingSelectionEnd();
        }
        return;
    }
    await finishDrawing();
    handleSelectionEnd();
};

const handleKeyDown = (e: KeyboardEvent): void => {
    if (e.key === 'Delete' && selectedDrawingIds.value.length > 0) {
        bulkDeleteSelectedDrawings();
    } else if (e.key === 'Delete' && selectedRemovableTokens.value.length > 0) {
        bulkRemoveSelectedTokens();
    }
};

const handleWindowMouseUp = (e: MouseEvent): void => {
    if (e.button === 1) isPanning.value = false;
    // Puszczenie przycisku poza planszą (np. nad panelem) też kończy rysowanie i wymazywanie
    if (e.button === 0) {
        finishDrawing();
        finishErasing();
    }
};

// Po przełączeniu okna przeglądarka może w ogóle nie zgłosić puszczenia przycisku
const handleWindowBlur = (): void => {
    finishDrawing();
    finishErasing();
};

const onToggleBoard = async (): Promise<void> => {
    const next = !showCombatBoard.value;
    try {
        await axios.post('/session/combat/board-toggle', { is_open: next });
    } catch (e) {
        console.error('Błąd przełączania planszy', e);
        // Fallback lokalny — przynajmniej MG widzi
        showCombatBoard.value = next;
    }
};

onMounted(async () => {
    fetchDrawings().catch((e: unknown) => console.error('Błąd pobierania rysunków', e));
    fetchTokens().catch((e: unknown) => console.error('Błąd pobierania tokenów', e));
    fetchMessages().catch((e: unknown) => console.error('Błąd pobierania wiadomości', e));
    fetchAssets().catch((e: unknown) => console.error('Błąd pobierania zasobów', e));
    window.addEventListener('resize', updateSize);
    window.addEventListener('keydown', handleKeyDown);
    window.addEventListener('mouseup', handleWindowMouseUp);
    window.addEventListener('blur', handleWindowBlur);

    subscribeRealtime();
    emitter.on('luck-spent', onLuckSpent);

    // Pobierz stan widoczności planszy (np. po odświeżeniu strony)
    try {
        const { data } = await axios.get<{ is_open: boolean }>('/session/combat/board-visible');
        showCombatBoard.value = data.is_open;
    } catch { /* ignoruj — domyślnie false */ }

    window.Echo.private(`combat.${props.campaignId}`)
        .listen('.combat', (e: { type: string; state: { is_open?: boolean } | null }) => {
            if (e.type === 'board-visibility') {
                showCombatBoard.value = e.state?.is_open ?? false;
            } else if (e.type === 'ended') {
                showCombatBoard.value = false;
            }
        });
});
onUnmounted(() => {
    window.removeEventListener('resize', updateSize);
    window.removeEventListener('keydown', handleKeyDown);
    window.removeEventListener('mouseup', handleWindowMouseUp);
    window.removeEventListener('blur', handleWindowBlur);
    emitter.off('luck-spent', onLuckSpent);
    REALTIME_CHANNELS.value.forEach(channel => window.Echo.leave(channel));
});
</script>

<style scoped>
.game-container {
    position: fixed; /* Wyrywa element z normalnego układu */
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background-color: #1a1a1a; /* Jeszcze ciemniejszy, bitewny kolor */
    z-index: 9999; /* Musi być wyżej niż Twój header "Book of Grudges" */
    overflow: hidden;
}

/* Dodatek: styl dla przycisku wyjścia, jeśli będziesz go chciał */
.exit-button {
    position: absolute;
    top: 20px;
    right: 20px;
    z-index: 10000;
    padding: 10px;
    background: #444;
    color: white;
    cursor: pointer;
}
.toolbar {
    position: fixed;
    top: 20px;
    left: 20px;
    z-index: 10001;
    display: flex;
    gap: 10px;
    background: rgba(0,0,0,0.7);
    padding: 10px;
    border-radius: 8px;
    border: 1px solid #d4af37;
}
button { background: #333; color: white; border: 1px solid #555; padding: 5px 10px; cursor: pointer; }
button.active { background: #d4af37; color: black; }

/* .chat-container — zastąpiony przez FloatingPanel */

/* Link do karty bohatera w nagłówku czatu */
.hero-sheet-link {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.85rem;
    color: #7a5035;
    text-decoration: none;
    padding: 2px 4px;
    border-radius: 3px;
    line-height: 1;
    transition: color 0.15s;
}
.hero-sheet-link:hover { color: #d4af37; }

/* Wewnętrzny layout czatu — karty wiadomości (.chat-messages, .message-*-card) są teraz
   w MessageThread.vue, a wybór rzutu (.chat-actions, .skill-picker, .dice-picker) w RollPicker.vue —
   oba współdzielone z PrivateChatPanel.vue. */

/* Dice overlay */
.dice-overlay {
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.82);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    border-radius: inherit;
    z-index: 20;
}

.dice-overlay-die {
    font-size: 3rem;
    animation: diceSpin 0.6s ease-in-out infinite alternate;
    filter: drop-shadow(0 0 12px rgba(212, 175, 55, 0.8));
}

.dice-overlay-label {
    color: #d4af37;
    font-size: 0.85rem;
    letter-spacing: 1px;
    text-transform: uppercase;
}

@keyframes diceSpin {
    from { transform: rotate(-20deg) scale(0.9); }
    to   { transform: rotate(20deg)  scale(1.1); }
}

.chat-input-area {
    padding: 10px;
    display: flex;
    gap: 5px;
    background: #111;
}

.chat-input-area input {
    flex: 1;
    background: #222;
    border: 1px solid #444;
    color: white;
    padding: 5px;
    border-radius: 4px;
}

.chat-input-area button {
    background: #d4af37;
    border: none;
    color: black;
    padding: 0 10px;
    cursor: pointer;
    border-radius: 4px;
}

/* ── Layers panel — zastąpiony przez FloatingPanel ── */
/* Treść wewnątrz panelu warstw */
.layer-list-body {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 6px;
    overflow-y: auto;
    height: 100%;
}

.layer-row {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 5px 6px;
    border-radius: 5px;
    cursor: pointer;
    border: 1px solid transparent;
    transition: background 0.12s, border-color 0.12s;
}

.layer-row:hover { background: rgba(255,255,255,0.05); border-color: #444; }

.layer-active {
    background: rgba(212, 175, 55, 0.1) !important;
    border-color: #d4af37 !important;
}

.layer-color-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    flex-shrink: 0;
}

.layer-name {
    flex: 1;
    font-size: 0.78rem;
    color: #ccc;
    white-space: nowrap;
}

.layer-active .layer-name { color: #f5d97b; font-weight: 700; }

.layer-actions {
    display: flex;
    gap: 2px;
}

.layer-icon-btn {
    background: none;
    border: none;
    padding: 1px 3px;
    font-size: 0.75rem;
    cursor: pointer;
    color: #888;
    border-radius: 3px;
    line-height: 1;
    transition: background 0.1s, color 0.1s;
}

.layer-icon-btn:hover { background: rgba(255,255,255,0.08); color: #ddd; }

.layer-move-btn {
    background: none;
    border: 1px solid #555;
    padding: 1px 4px;
    font-size: 0.7rem;
    cursor: pointer;
    color: #aaa;
    border-radius: 3px;
    line-height: 1;
    transition: border-color 0.1s, color 0.1s, background 0.1s;
}

.layer-move-btn:hover {
    border-color: #d4af37;
    color: #d4af37;
    background: rgba(212, 175, 55, 0.1);
}

.layers-divider {
    height: 1px;
    background: #333;
    margin: 2px 4px;
}

.stage-wrapper {
    position: absolute;
    inset: 0;
}

.stage-wrapper.cursor-grab canvas {
    cursor: grabbing !important;
}

.zoom-control {
    display: flex;
    align-items: center;
    gap: 2px;
    background: rgba(0,0,0,0.4);
    border: 1px solid #555;
    border-radius: 4px;
    padding: 0 4px;
}

.zoom-btn {
    background: none;
    border: none;
    color: #ccc;
    font-size: 1rem;
    line-height: 1;
    padding: 2px 6px;
    cursor: pointer;
}

.zoom-btn:hover { color: #d4af37; }

.zoom-label {
    font-size: 0.72rem;
    color: #ccc;
    min-width: 38px;
    text-align: center;
    cursor: pointer;
    font-family: monospace;
}

.zoom-label:hover { color: #d4af37; }

/* ── Schowek — zastąpiony przez FloatingPanel ── */
.stash-body {
    padding: 10px;
    overflow-y: auto;
    height: 100%;
}

.stash-upload {
    display: flex;
    gap: 8px;
    margin-bottom: 10px;
    align-items: center;
}

.stash-type-select {
    background: #1a1a1a;
    border: 1px solid #444;
    color: #ccc;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.82rem;
    cursor: pointer;
}

.stash-upload-btn {
    background: #1a1500;
    border: 1px solid #d4af37;
    color: #d4af37;
    padding: 5px 14px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 0.82rem;
    white-space: nowrap;
    transition: background 0.12s;
}

.stash-upload-btn:hover { background: #2a2000; }
.stash-uploading { opacity: 0.6; cursor: not-allowed; }

.stash-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    max-height: 220px;
    overflow-y: auto;
}

.stash-item {
    position: relative;
    width: 80px;
    border: 1px solid #333;
    border-radius: 6px;
    background: #111;
    cursor: grab;
    overflow: hidden;
    transition: border-color 0.12s;
}

.stash-item:hover { border-color: #d4af37; }
.stash-item:active { cursor: grabbing; }

.stash-thumb {
    width: 100%;
    height: 60px;
    object-fit: cover;
    display: block;
}

.stash-item-footer {
    display: flex;
    align-items: center;
    padding: 2px 4px;
    gap: 2px;
}

.stash-item-name {
    flex: 1;
    font-size: 0.6rem;
    color: #aaa;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.stash-item-delete {
    background: none;
    border: none;
    color: #666;
    font-size: 0.65rem;
    cursor: pointer;
    padding: 1px 3px;
    border-radius: 2px;
    line-height: 1;
    flex-shrink: 0;
}

.stash-item-delete:hover { color: #e74c3c; background: rgba(231,76,60,0.1); }

.stash-type-badge {
    position: absolute;
    top: 3px;
    right: 3px;
    background: rgba(0,0,0,0.7);
    color: #d4af37;
    font-size: 0.5rem;
    padding: 1px 4px;
    border-radius: 3px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.stash-empty {
    color: #444;
    font-size: 0.8rem;
    padding: 12px;
    width: 100%;
    text-align: center;
}

.delete-selected-btn {
    background: #3a0a0a;
    border: 1px solid #c0392b;
    color: #e74c3c;
    padding: 5px 12px;
    border-radius: 4px;
    cursor: pointer;
    font-size: 0.82rem;
    font-weight: 600;
    transition: background 0.15s, color 0.15s;
    white-space: nowrap;
}

.delete-selected-btn:hover {
    background: #5a1010;
    color: #ff6b6b;
    border-color: #e74c3c;
}

/* ── Schowek tokenów NPC — zastąpiony przez FloatingPanel ── */
.npc-stash-body {
    display: flex;
    flex-direction: column;
    gap: 0;
    padding: 6px;
    height: 100%;
    overflow: hidden;
}

.npc-search {
    width: 100%;
    background: #111;
    border: 1px solid #3a3a3a;
    border-radius: 4px;
    color: #e4d8b4;
    font-size: 0.75rem;
    padding: 4px 8px;
    margin-bottom: 6px;
    outline: none;
    box-sizing: border-box;
    transition: border-color 0.15s;
}

.npc-filter {
    display: flex;
    gap: 4px;
    margin-bottom: 6px;
}

.npc-filter button {
    flex: 1;
    background: #111;
    border: 1px solid #3a3a3a;
    border-radius: 4px;
    color: #999;
    font-size: 0.7rem;
    padding: 3px 4px;
    cursor: pointer;
}

.npc-filter button.active {
    border-color: #d4af37;
    color: #e4d8b4;
}

.npc-search:focus {
    border-color: #d4af37;
}

.npc-search::placeholder {
    color: #555;
}

.npc-stash-scroll {
    flex: 1;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 4px;
    scrollbar-width: thin;
    scrollbar-color: #3a3a3a transparent;
}

.npc-stash-scroll::-webkit-scrollbar { width: 4px; }
.npc-stash-scroll::-webkit-scrollbar-track { background: transparent; }
.npc-stash-scroll::-webkit-scrollbar-thumb { background: #3a3a3a; border-radius: 2px; }

.npc-token-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 5px 7px;
    border-radius: 5px;
    background: rgba(255,255,255,0.04);
    border: 1px solid transparent;
    transition: background 0.15s, border-color 0.15s;
    cursor: grab;
}

.npc-token-item[draggable="false"],
.npc-token-item.npc-on-map {
    cursor: default;
    opacity: 0.75;
}

.npc-token-item:not(.npc-on-map):hover {
    background: rgba(212, 175, 55, 0.1);
    border-color: #d4af37;
}

.npc-token-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    overflow: hidden;
    flex-shrink: 0;
    border: 1px solid #5e4128;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #1b1b18;
}

.npc-token-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.npc-token-placeholder {
    font-size: 1.1rem;
}

.npc-token-info {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.npc-token-name {
    font-size: 0.78rem;
    color: #e4d8b4;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.npc-on-map-badge {
    font-size: 0.65rem;
    color: #d4af37;
}

.npc-token-actions {
    display: flex;
    flex-direction: column;
    gap: 2px;
    flex-shrink: 0;
}

.npc-action-btn {
    background: none;
    border: none;
    color: #8b5a2b;
    font-size: 0.85rem;
    cursor: pointer;
    padding: 1px 4px;
    border-radius: 3px;
    line-height: 1;
    transition: color 0.15s;
}

.npc-action-btn:hover {
    color: #d4af37;
}

.npc-remove-btn {
    background: none;
    border: none;
    color: #8b5a2b;
    font-size: 0.75rem;
    cursor: pointer;
    padding: 1px 4px;
    border-radius: 3px;
    line-height: 1;
    transition: color 0.15s;
}

.npc-remove-btn:hover {
    color: #e74c3c;
}

</style>
