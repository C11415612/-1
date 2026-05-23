<!-- 圖示選擇器組件 -->
<div x-data="iconPicker()" class="icon-picker-component">
    <input type="hidden" :name="fieldName" x-model="selectedIcon">
    
    <!-- 顯示當前選擇的圖示 -->
    <div class="flex items-center gap-3 mb-3">
        <div class="w-12 h-12 rounded-lg bg-slate-800 flex items-center justify-center text-2xl" 
             :class="selectedIcon ? 'text-accent' : 'text-slate-600'">
            <i :class="'fas ' + selectedIcon" x-show="selectedIcon"></i>
            <i class="fas fa-image" x-show="!selectedIcon"></i>
        </div>
        <div>
            <div class="text-sm font-bold text-white" x-text="selectedIcon || '未選擇圖示'"></div>
            <button type="button" @click="showPicker = true" 
                    class="text-xs text-accent hover:text-accent/80 transition-colors">
                點擊選擇圖示
            </button>
        </div>
    </div>
    
    <!-- 圖示選擇器彈窗 -->
    <div x-show="showPicker" 
         x-cloak
         class="fixed inset-0 bg-black/80 flex items-center justify-center z-50 p-4"
         @click.self="showPicker = false">
        <div class="bg-slate-900 rounded-2xl max-w-4xl w-full max-h-[80vh] overflow-hidden border border-white/10">
            <!-- 標題 -->
            <div class="flex items-center justify-between p-6 border-b border-white/10">
                <h3 class="text-xl font-bold text-white">選擇圖示</h3>
                <button type="button" @click="showPicker = false" 
                        class="text-slate-400 hover:text-white transition-colors">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
            
            <!-- 搜尋 -->
            <div class="p-6 border-b border-white/10">
                <input type="text" 
                       x-model="searchQuery"
                       placeholder="搜尋圖示名稱..."
                       class="w-full bg-slate-800 border border-white/10 rounded-lg px-4 py-2 text-white">
            </div>
            
            <!-- 圖示分類 -->
            <div class="p-6 overflow-y-auto max-h-[50vh]">
                <template x-for="category in filteredCategories" :key="category.name">
                    <div class="mb-6">
                        <h4 class="text-sm font-bold text-slate-400 mb-3" x-text="category.name"></h4>
                        <div class="grid grid-cols-6 md:grid-cols-10 gap-2">
                            <template x-for="icon in category.icons" :key="icon.class">
                                <button type="button"
                                        @click="selectIcon(icon.class)"
                                        class="aspect-square rounded-lg flex flex-col items-center justify-center gap-1 transition-all hover:bg-slate-800"
                                        :class="selectedIcon === icon.class ? 'bg-accent text-white' : 'bg-slate-800/50 text-slate-400'"
                                        :title="icon.name">
                                    <i :class="'fas ' + icon.class + ' text-xl'"></i>
                                    <span class="text-[10px]" x-text="icon.name"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
                
                <div x-show="filteredCategories.length === 0" class="text-center py-12 text-slate-500">
                    <i class="fas fa-search text-4xl mb-4"></i>
                    <div>找不到符合的圖示</div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function iconPicker() {
    return {
        fieldName: '<?php echo $field_name ?? "icon"; ?>',
        selectedIcon: '<?php echo $current_icon ?? ""; ?>',
        showPicker: false,
        searchQuery: '',
        
        categories: [
            {
                name: '常用圖示',
                icons: [
                    { class: 'fa-home', name: '首頁' },
                    { class: 'fa-user', name: '用戶' },
                    { class: 'fa-users', name: '多人' },
                    { class: 'fa-calendar', name: '日曆' },
                    { class: 'fa-clock', name: '時鐘' },
                    { class: 'fa-star', name: '星星' },
                    { class: 'fa-heart', name: '愛心' },
                    { class: 'fa-check', name: '勾選' },
                    { class: 'fa-times', name: '關閉' },
                    { class: 'fa-plus', name: '加號' },
                ]
            },
            {
                name: '運動相關',
                icons: [
                    { class: 'fa-tennis-ball', name: '網球' },
                    { class: 'fa-trophy', name: '獎盃' },
                    { class: 'fa-medal', name: '獎牌' },
                    { class: 'fa-running', name: '跑步' },
                    { class: 'fa-dumbbell', name: '啞鈴' },
                    { class: 'fa-heartbeat', name: '心跳' },
                    { class: 'fa-stopwatch', name: '碼表' },
                    { class: 'fa-flag-checkered', name: '旗幟' },
                ]
            },
            {
                name: '教學相關',
                icons: [
                    { class: 'fa-graduation-cap', name: '畢業帽' },
                    { class: 'fa-book', name: '書本' },
                    { class: 'fa-chalkboard-teacher', name: '教學' },
                    { class: 'fa-user-graduate', name: '學生' },
                    { class: 'fa-certificate', name: '證書' },
                    { class: 'fa-pencil-alt', name: '鉛筆' },
                    { class: 'fa-clipboard-list', name: '清單' },
                ]
            },
            {
                name: '箭頭方向',
                icons: [
                    { class: 'fa-arrow-right', name: '右箭頭' },
                    { class: 'fa-arrow-left', name: '左箭頭' },
                    { class: 'fa-arrow-up', name: '上箭頭' },
                    { class: 'fa-arrow-down', name: '下箭頭' },
                    { class: 'fa-chevron-right', name: '右尖括號' },
                    { class: 'fa-chevron-left', name: '左尖括號' },
                    { class: 'fa-angle-right', name: '右角括號' },
                    { class: 'fa-angle-left', name: '左角括號' },
                ]
            },
            {
                name: '聯絡通訊',
                icons: [
                    { class: 'fa-phone', name: '電話' },
                    { class: 'fa-envelope', name: '信封' },
                    { class: 'fa-comment', name: '留言' },
                    { class: 'fa-comments', name: '對話' },
                    { class: 'fa-map-marker-alt', name: '地標' },
                    { class: 'fa-globe', name: '地球' },
                ]
            },
            {
                name: '社群媒體',
                icons: [
                    { class: 'fa-facebook', name: 'Facebook' },
                    { class: 'fa-instagram', name: 'Instagram' },
                    { class: 'fa-line', name: 'LINE' },
                    { class: 'fa-youtube', name: 'YouTube' },
                    { class: 'fa-twitter', name: 'Twitter' },
                ]
            },
            {
                name: '其他',
                icons: [
                    { class: 'fa-info-circle', name: '資訊' },
                    { class: 'fa-question-circle', name: '問號' },
                    { class: 'fa-exclamation-circle', name: '驚嘆號' },
                    { class: 'fa-bell', name: '鈴鐺' },
                    { class: 'fa-cog', name: '設定' },
                    { class: 'fa-search', name: '搜尋' },
                    { class: 'fa-edit', name: '編輯' },
                    { class: 'fa-trash', name: '刪除' },
                    { class: 'fa-download', name: '下載' },
                    { class: 'fa-upload', name: '上傳' },
                ]
            }
        ],
        
        get filteredCategories() {
            if (!this.searchQuery) return this.categories;
            
            const query = this.searchQuery.toLowerCase();
            return this.categories.map(category => ({
                name: category.name,
                icons: category.icons.filter(icon => 
                    icon.name.toLowerCase().includes(query) ||
                    icon.class.toLowerCase().includes(query)
                )
            })).filter(category => category.icons.length > 0);
        },
        
        selectIcon(iconClass) {
            this.selectedIcon = iconClass;
            this.showPicker = false;
        }
    }
}
</script>

<style>
[x-cloak] { display: none !important; }
</style>
