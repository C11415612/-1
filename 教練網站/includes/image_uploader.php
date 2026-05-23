<!-- 圖片上傳組件 - 統一使用本機檔案上傳 -->
<div x-data="imageUploader()" class="image-uploader-component">
    <input type="hidden" :name="fieldName" x-model="currentImage">
    
    <!-- 當前圖片預覽 -->
    <div class="mb-4">
        <label class="block text-sm font-bold text-white mb-2" x-text="label"></label>
        
        <div class="relative group">
            <!-- 圖片預覽區 -->
            <div class="aspect-video rounded-xl overflow-hidden bg-slate-800 border-2 border-dashed border-white/10 hover:border-accent/50 transition-all"
                 :class="currentImage ? 'border-solid border-accent/30' : ''">
                
                <!-- 已有圖片 -->
                <template x-if="currentImage">
                    <div class="relative w-full h-full">
                        <img :src="getImageUrl(currentImage)" 
                             class="w-full h-full object-cover"
                             :alt="label">
                        <div class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-3">
                            <button type="button" @click="$refs.fileInput.click()"
                                    class="px-4 py-2 bg-accent hover:bg-accent/80 text-white rounded-lg transition-all">
                                <i class="fas fa-upload mr-2"></i>更換圖片
                            </button>
                            <button type="button" @click="removeImage()"
                                    class="px-4 py-2 bg-red-500 hover:bg-red-600 text-white rounded-lg transition-all">
                                <i class="fas fa-trash mr-2"></i>移除
                            </button>
                        </div>
                    </div>
                </template>
                
                <!-- 無圖片 - 上傳區 -->
                <template x-if="!currentImage">
                    <div class="w-full h-full flex flex-col items-center justify-center p-8 cursor-pointer"
                         @click="$refs.fileInput.click()">
                        <i class="fas fa-cloud-upload-alt text-5xl text-slate-600 mb-4"></i>
                        <div class="text-white font-bold mb-2">點擊上傳圖片</div>
                        <div class="text-sm text-slate-400 text-center">
                            支援 JPG、PNG、GIF、WebP<br>
                            建議尺寸：<span x-text="recommendSize"></span>
                        </div>
                    </div>
                </template>
            </div>
            
            <!-- 檔案輸入 -->
            <input type="file" 
                   x-ref="fileInput"
                   @change="handleFileSelect($event)"
                   accept="image/jpeg,image/png,image/gif,image/webp"
                   class="hidden">
        </div>
        
        <!-- 上傳進度 -->
        <div x-show="uploading" class="mt-3">
            <div class="flex items-center gap-3">
                <div class="flex-1 bg-slate-800 rounded-full h-2 overflow-hidden">
                    <div class="bg-accent h-full transition-all duration-300" 
                         :style="`width: ${uploadProgress}%`"></div>
                </div>
                <span class="text-sm text-slate-400" x-text="`${uploadProgress}%`"></span>
            </div>
        </div>
        
        <!-- 錯誤訊息 -->
        <div x-show="error" class="mt-3 p-3 bg-red-500/10 border border-red-500/20 rounded-lg text-red-400 text-sm">
            <i class="fas fa-exclamation-circle mr-2"></i>
            <span x-text="error"></span>
        </div>
        
        <!-- 說明文字 -->
        <div class="mt-2 text-xs text-slate-500" x-show="helpText" x-text="helpText"></div>
    </div>
</div>

<script>
function imageUploader() {
    return {
        fieldName: '<?php echo $field_name ?? "image"; ?>',
        label: '<?php echo $label ?? "圖片"; ?>',
        currentImage: '<?php echo $current_image ?? ""; ?>',
        recommendSize: '<?php echo $recommend_size ?? "1920x1080"; ?>',
        helpText: '<?php echo $help_text ?? ""; ?>',
        uploading: false,
        uploadProgress: 0,
        error: '',
        
        getImageUrl(imagePath) {
            if (!imagePath) return '';
            // 如果是完整路徑，直接返回
            if (imagePath.startsWith('http')) return imagePath;
            // 否則加上 assets/images/ 前綴
            return '/assets/images/' + imagePath.replace(/^\/+/, '');
        },
        
        async handleFileSelect(event) {
            const file = event.target.files[0];
            if (!file) return;
            
            // 驗證檔案類型
            const validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!validTypes.includes(file.type)) {
                this.error = '請上傳 JPG、PNG、GIF 或 WebP 格式的圖片';
                return;
            }
            
            // 驗證檔案大小（最大 5MB）
            if (file.size > 5 * 1024 * 1024) {
                this.error = '圖片大小不能超過 5MB';
                return;
            }
            
            this.error = '';
            this.uploading = true;
            this.uploadProgress = 0;
            
            try {
                // 建立 FormData
                const formData = new FormData();
                formData.append('image', file);
                formData.append('field_name', this.fieldName);
                
                // 模擬上傳進度
                const progressInterval = setInterval(() => {
                    if (this.uploadProgress < 90) {
                        this.uploadProgress += 10;
                    }
                }, 100);
                
                // 上傳圖片
                const response = await fetch('/api/upload_image.php', {
                    method: 'POST',
                    body: formData
                });
                
                clearInterval(progressInterval);
                this.uploadProgress = 100;
                
                const result = await response.json();
                
                if (result.success) {
                    this.currentImage = result.filename;
                    setTimeout(() => {
                        this.uploading = false;
                        this.uploadProgress = 0;
                    }, 500);
                } else {
                    throw new Error(result.message || '上傳失敗');
                }
            } catch (err) {
                this.error = err.message || '上傳失敗，請稍後再試';
                this.uploading = false;
                this.uploadProgress = 0;
            }
        },
        
        removeImage() {
            if (confirm('確定要移除此圖片嗎？')) {
                this.currentImage = '';
            }
        }
    }
}
</script>
