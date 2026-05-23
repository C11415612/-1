<?php
/**
 * 圖片裁切組件
 * 使用 Cropper.js 提供專業的圖片裁切功能
 * 
 * 必要參數:
 * - $field_name: 欄位名稱
 * - $label: 顯示標籤
 * 
 * 可選參數:
 * - $current_image: 當前圖片路徑
 * - $aspect_ratio: 裁切比例 (16/9, 4/3, 1/1, 'free')
 * - $max_width: 最大寬度 (預設 1920)
 * - $max_height: 最大高度 (預設 1080)
 * - $help_text: 說明文字
 */

$field_name = $field_name ?? 'image';
$label = $label ?? '圖片';
$current_image = $current_image ?? '';
$aspect_ratio = $aspect_ratio ?? 16/9;
$max_width = $max_width ?? 1920;
$max_height = $max_height ?? 1080;
$help_text = $help_text ?? '';
$unique_id = 'cropper_' . uniqid();
?>

<div class="image-cropper-container" x-data="imageCropper_<?php echo $unique_id; ?>()">
    <!-- 隱藏欄位：儲存裁切後的 base64 圖片 -->
    <input type="hidden" name="<?php echo $field_name; ?>" x-model="croppedImage">
    
    <!-- 標籤 -->
    <label class="block text-white font-bold mb-2">
        <i class="fas fa-image mr-2"></i><?php echo htmlspecialchars($label); ?>
    </label>
    
    <!-- 當前圖片預覽 -->
    <?php if ($current_image): ?>
    <div class="mb-4 p-4 bg-slate-800/50 rounded-lg border border-white/10">
        <div class="text-sm text-slate-400 mb-2">當前圖片</div>
        <img src="/assets/images/<?php echo htmlspecialchars($current_image); ?>" 
             alt="當前圖片" 
             class="max-h-32 rounded-lg">
    </div>
    <?php endif; ?>
    
    <!-- 上傳區域 -->
    <div class="mb-4">
        <div class="flex items-center gap-3">
            <label class="btn btn-primary cursor-pointer">
                <i class="fas fa-upload mr-2"></i>選擇圖片
                <input type="file" 
                       accept="image/jpeg,image/png,image/gif,image/webp"
                       @change="handleFileSelect"
                       class="hidden">
            </label>
            
            <!-- 比例選擇 -->
            <select @change="changeAspectRatio" 
                    class="bg-slate-800 border border-white/10 rounded-lg px-4 py-2 text-white text-sm">
                <option value="16/9" <?php echo $aspect_ratio == 16/9 ? 'selected' : ''; ?>>16:9 (橫幅)</option>
                <option value="4/3" <?php echo $aspect_ratio == 4/3 ? 'selected' : ''; ?>>4:3 (標準)</option>
                <option value="1/1" <?php echo $aspect_ratio == 1 ? 'selected' : ''; ?>>1:1 (正方形)</option>
                <option value="3/4" <?php echo $aspect_ratio == 3/4 ? 'selected' : ''; ?>>3:4 (直立)</option>
                <option value="free">自由裁切</option>
            </select>
        </div>
        
        <?php if ($help_text): ?>
        <p class="text-xs text-slate-500 mt-2">
            <i class="fas fa-info-circle mr-1"></i><?php echo htmlspecialchars($help_text); ?>
        </p>
        <?php endif; ?>
    </div>
    
    <!-- 載入中提示 -->
    <div x-show="loading" 
         x-cloak
         class="mb-4 p-8 bg-slate-900/80 rounded-lg border border-white/10 text-center">
        <i class="fas fa-spinner fa-spin text-3xl text-accent mb-3"></i>
        <div class="text-white">正在處理圖片...</div>
    </div>
    
    <!-- 裁切區域 (初始隱藏) -->
    <div x-show="showCropper" 
         x-cloak
         class="mb-4 p-4 bg-slate-900/80 rounded-lg border border-white/10">
        
        <div class="mb-3 flex items-center justify-between">
            <div class="text-sm font-bold text-white">
                <i class="fas fa-crop mr-2"></i>調整裁切範圍
            </div>
            <div class="flex items-center gap-2">
                <!-- 工具按鈕 -->
                <button type="button" 
                        @click="rotateCropper(-90)"
                        class="px-3 py-1 bg-slate-700 hover:bg-slate-600 rounded text-white text-sm"
                        title="逆時針旋轉">
                    <i class="fas fa-undo"></i>
                </button>
                <button type="button" 
                        @click="rotateCropper(90)"
                        class="px-3 py-1 bg-slate-700 hover:bg-slate-600 rounded text-white text-sm"
                        title="順時針旋轉">
                    <i class="fas fa-redo"></i>
                </button>
                <button type="button" 
                        @click="flipCropper('horizontal')"
                        class="px-3 py-1 bg-slate-700 hover:bg-slate-600 rounded text-white text-sm"
                        title="水平翻轉">
                    <i class="fas fa-arrows-alt-h"></i>
                </button>
                <button type="button" 
                        @click="flipCropper('vertical')"
                        class="px-3 py-1 bg-slate-700 hover:bg-slate-600 rounded text-white text-sm"
                        title="垂直翻轉">
                    <i class="fas fa-arrows-alt-v"></i>
                </button>
                <button type="button" 
                        @click="resetCropper"
                        class="px-3 py-1 bg-slate-700 hover:bg-slate-600 rounded text-white text-sm"
                        title="重置">
                    <i class="fas fa-sync"></i>
                </button>
            </div>
        </div>
        
        <!-- 圖片容器 -->
        <div class="relative bg-slate-950 rounded-lg overflow-hidden" style="max-height: 500px;">
            <img id="<?php echo $unique_id; ?>_image" 
                 src="" 
                 alt="待裁切圖片"
                 class="max-w-full">
        </div>
        
        <!-- 裁切資訊 -->
        <div class="mt-3 grid grid-cols-4 gap-2 text-xs text-slate-400">
            <div>
                <span class="text-slate-500">寬度:</span>
                <span x-text="cropData.width ? Math.round(cropData.width) + 'px' : '-'"></span>
            </div>
            <div>
                <span class="text-slate-500">高度:</span>
                <span x-text="cropData.height ? Math.round(cropData.height) + 'px' : '-'"></span>
            </div>
            <div>
                <span class="text-slate-500">X:</span>
                <span x-text="cropData.x ? Math.round(cropData.x) : '-'"></span>
            </div>
            <div>
                <span class="text-slate-500">Y:</span>
                <span x-text="cropData.y ? Math.round(cropData.y) : '-'"></span>
            </div>
        </div>
        
        <!-- 操作按鈕 -->
        <div class="mt-4 flex items-center gap-3">
            <button type="button" 
                    @click="cropImage"
                    class="btn btn-primary">
                <i class="fas fa-check mr-2"></i>確認裁切
            </button>
            <button type="button" 
                    @click="cancelCrop"
                    class="btn bg-slate-700 hover:bg-slate-600">
                <i class="fas fa-times mr-2"></i>取消
            </button>
        </div>
    </div>
    
    <!-- 裁切結果預覽 -->
    <div x-show="croppedImage" 
         x-cloak
         class="p-4 bg-green-500/10 border border-green-500/20 rounded-lg">
        <div class="flex items-start gap-4">
            <div class="flex-shrink-0">
                <img :src="croppedImage" 
                     alt="裁切結果" 
                     class="max-h-32 rounded-lg border-2 border-green-500/50">
            </div>
            <div class="flex-1">
                <div class="text-green-400 font-bold mb-1">
                    <i class="fas fa-check-circle mr-2"></i>圖片已裁切完成
                </div>
                <div class="text-xs text-slate-400 mb-2">
                    圖片已優化並準備上傳
                </div>
                <button type="button" 
                        @click="removeCroppedImage"
                        class="text-xs text-red-400 hover:text-red-300">
                    <i class="fas fa-trash mr-1"></i>移除並重新選擇
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Cropper.js CSS -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.css">

<!-- Cropper.js Script -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.1/cropper.min.js"></script>

<script>
function imageCropper_<?php echo $unique_id; ?>() {
    return {
        showCropper: false,
        loading: false,
        croppedImage: '',
        cropper: null,
        currentAspectRatio: <?php echo is_numeric($aspect_ratio) ? $aspect_ratio : 'NaN'; ?>,
        maxWidth: <?php echo $max_width; ?>,
        maxHeight: <?php echo $max_height; ?>,
        cropData: {
            width: 0,
            height: 0,
            x: 0,
            y: 0
        },
        
        handleFileSelect(event) {
            const file = event.target.files[0];
            if (!file) return;
            
            // 驗證檔案類型
            if (!file.type.match('image.*')) {
                alert('請選擇圖片檔案');
                return;
            }
            
            // 驗證檔案大小 (5MB)
            if (file.size > 5 * 1024 * 1024) {
                alert('圖片檔案不可超過 5MB');
                return;
            }
            
            // 讀取並預處理圖片
            const reader = new FileReader();
            reader.onload = (e) => {
                this.preProcessImage(e.target.result);
            };
            reader.readAsDataURL(file);
        },
        
        preProcessImage(imageData) {
            this.loading = true;
            
            // 建立圖片物件
            const img = new Image();
            img.onload = () => {
                // 計算縮放比例（限制最大寬度/高度為 2000px）
                const maxDimension = 2000;
                let width = img.width;
                let height = img.height;
                
                if (width > maxDimension || height > maxDimension) {
                    if (width > height) {
                        height = (height / width) * maxDimension;
                        width = maxDimension;
                    } else {
                        width = (width / height) * maxDimension;
                        height = maxDimension;
                    }
                }
                
                // 建立 canvas 並縮放圖片
                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);
                
                // 轉換為 base64 並初始化裁切器
                const resizedImage = canvas.toDataURL('image/jpeg', 0.95);
                this.loading = false;
                this.initCropper(resizedImage);
            };
            img.onerror = () => {
                this.loading = false;
                alert('圖片載入失敗，請重試');
            };
            img.src = imageData;
        },
        
        initCropper(imageData) {
            this.showCropper = true;
            
            // 等待 DOM 更新
            this.$nextTick(() => {
                const image = document.getElementById('<?php echo $unique_id; ?>_image');
                image.src = imageData;
                
                // 銷毀舊的 cropper
                if (this.cropper) {
                    this.cropper.destroy();
                }
                
                // 初始化 Cropper.js
                this.cropper = new Cropper(image, {
                    aspectRatio: this.currentAspectRatio,
                    viewMode: 1,
                    dragMode: 'move',
                    autoCropArea: 0.8,
                    restore: false,
                    guides: true,
                    center: true,
                    highlight: true,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                    toggleDragModeOnDblclick: false,
                    crop: (event) => {
                        this.cropData = {
                            width: event.detail.width,
                            height: event.detail.height,
                            x: event.detail.x,
                            y: event.detail.y
                        };
                    }
                });
            });
        },
        
        changeAspectRatio(event) {
            const value = event.target.value;
            let ratio = NaN;
            
            if (value === '16/9') ratio = 16/9;
            else if (value === '4/3') ratio = 4/3;
            else if (value === '1/1') ratio = 1;
            else if (value === '3/4') ratio = 3/4;
            else if (value === 'free') ratio = NaN;
            
            this.currentAspectRatio = ratio;
            
            if (this.cropper) {
                this.cropper.setAspectRatio(ratio);
            }
        },
        
        rotateCropper(degree) {
            if (this.cropper) {
                this.cropper.rotate(degree);
            }
        },
        
        flipCropper(direction) {
            if (this.cropper) {
                if (direction === 'horizontal') {
                    this.cropper.scaleX(-this.cropper.getData().scaleX || -1);
                } else {
                    this.cropper.scaleY(-this.cropper.getData().scaleY || -1);
                }
            }
        },
        
        resetCropper() {
            if (this.cropper) {
                this.cropper.reset();
            }
        },
        
        cropImage() {
            if (!this.cropper) return;
            
            // 取得裁切後的 canvas
            const canvas = this.cropper.getCroppedCanvas({
                maxWidth: this.maxWidth,
                maxHeight: this.maxHeight,
                fillColor: '#fff',
                imageSmoothingEnabled: true,
                imageSmoothingQuality: 'high'
            });
            
            // 轉換為 base64
            this.croppedImage = canvas.toDataURL('image/jpeg', 0.9);
            
            // 隱藏裁切器
            this.showCropper = false;
            
            // 銷毀 cropper
            if (this.cropper) {
                this.cropper.destroy();
                this.cropper = null;
            }
        },
        
        cancelCrop() {
            this.showCropper = false;
            
            if (this.cropper) {
                this.cropper.destroy();
                this.cropper = null;
            }
        },
        
        removeCroppedImage() {
            this.croppedImage = '';
            this.showCropper = false;
        }
    }
}
</script>

<style>
[x-cloak] { display: none !important; }

.cropper-view-box,
.cropper-face {
    border-radius: 0;
}

.cropper-point {
    width: 10px;
    height: 10px;
    background-color: #3b82f6;
    border-radius: 50%;
}

.cropper-line {
    background-color: #3b82f6;
}

.cropper-dashed {
    border-color: rgba(59, 130, 246, 0.5);
}
</style>
