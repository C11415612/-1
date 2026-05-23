<footer class="bg-primary-light border-t border-white/10 pt-16 pb-24 md:pb-8 mt-20 relative overflow-hidden">
    <div class="absolute top-0 left-1/2 -translate-x-1/2 w-full h-[1px] bg-gradient-to-r from-transparent via-green-500/50 to-transparent"></div>

    <div class="container mx-auto px-6 relative z-10">

        <!-- 如何開始 -->
        <?php
        $step_1_title = getSetting('step_1_title', '');
        $step_2_title = getSetting('step_2_title', '');
        $step_3_title = getSetting('step_3_title', '');
        if ($step_1_title || $step_2_title || $step_3_title):
        ?>
        <div class="mb-14">
            <h4 class="text-white font-bold text-lg mb-6 text-center">
                <i class="fas fa-route text-green-400 mr-2"></i><?php echo htmlspecialchars(getSetting('steps_title', '如何開始')); ?>
            </h4>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 max-w-3xl mx-auto">
                <?php
                $footer_step_colors = [
                    1 => ['bg' => 'bg-green-500', 'text' => 'text-green-400'],
                    2 => ['bg' => 'bg-blue-500', 'text' => 'text-blue-400'],
                    3 => ['bg' => 'bg-purple-500', 'text' => 'text-purple-400'],
                ];
                $footer_step_icons = [1 => 'fa-edit', 2 => 'fa-phone', 3 => 'fa-play'];
                for ($fsi = 1; $fsi <= 3; $fsi++):
                    $fs_title = getSetting("step_{$fsi}_title", '');
                    $fs_desc = getSetting("step_{$fsi}_desc", '');
                    $fs_link_url = getSetting("step_{$fsi}_link_url", '');
                    $fs_link_text = getSetting("step_{$fsi}_link_text", '');
                    if (!$fs_title) continue;
                    $fsc = $footer_step_colors[$fsi];
                ?>
                <div class="flex items-start gap-4 text-center md:text-left">
                    <div class="w-10 h-10 rounded-xl <?php echo $fsc['bg']; ?> text-white font-bold text-lg flex items-center justify-center flex-shrink-0 shadow-lg">
                        <?php echo $fsi; ?>
                    </div>
                    <div class="flex-1">
                        <h5 class="text-white font-bold text-sm mb-1"><?php echo htmlspecialchars($fs_title); ?></h5>
                        <p class="text-slate-400 text-xs leading-relaxed"><?php echo htmlspecialchars($fs_desc); ?></p>
                        <?php if ($fs_link_url && $fs_link_text): ?>
                        <a href="<?php echo htmlspecialchars($fs_link_url); ?>" target="_blank" class="inline-flex items-center gap-1 mt-2 <?php echo $fsc['text']; ?> text-xs font-medium hover:opacity-80 transition-colors">
                            <?php echo htmlspecialchars($fs_link_text); ?> <i class="fas fa-external-link-alt text-[10px]"></i>
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endfor; ?>
            </div>
        </div>
        <div class="border-t border-white/10 mb-12"></div>
        <?php endif; ?>

        <div class="grid md:grid-cols-3 gap-12 mb-12 text-center md:text-left">
            <div class="col-span-2">
                <div class="flex items-center justify-center md:justify-start mb-6">
                    <img src="https://www.mit-machining.com/store_image/jtzstennis/L173494272836.png" 
                         alt="風行網球" 
                         class="h-16 w-auto">
                </div>
                <p class="text-slate-400 leading-relaxed mb-6 max-w-sm mx-auto md:mx-0">
                    讓網球風行，是多少網球愛好者、網球教練的嚮往。風行網球團隊由國立師範大學選手組成，讓教育結合專長，學以致用。
                </p>
                <div class="flex justify-center md:justify-start gap-4">
                    <a href="https://www.facebook.com" target="_blank" class="w-10 h-10 rounded-full bg-white/5 flex items-center justify-center text-white hover:bg-blue-600 hover:scale-110 transition-all">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="https://www.instagram.com" target="_blank" class="w-10 h-10 rounded-full bg-white/5 flex items-center justify-center text-white hover:bg-gradient-to-br hover:from-purple-600 hover:to-pink-500 hover:scale-110 transition-all">
                        <i class="fab fa-instagram"></i>
                    </a>
                    <a href="https://line.me" target="_blank" class="w-10 h-10 rounded-full bg-white/5 flex items-center justify-center text-white hover:bg-green-500 hover:scale-110 transition-all">
                        <i class="fab fa-line"></i>
                    </a>
                    <a href="https://www.youtube.com" target="_blank" class="w-10 h-10 rounded-full bg-white/5 flex items-center justify-center text-white hover:bg-red-600 hover:scale-110 transition-all">
                        <i class="fab fa-youtube"></i>
                    </a>
                </div>
            </div>

            <div>
                <h4 class="text-white font-bold mb-6">聯絡資訊</h4>
                <ul class="space-y-4">
                    <li class="flex flex-col md:flex-row items-center md:items-start gap-3 text-slate-400">
                        <i class="fas fa-phone mt-1 text-green-400 flex-shrink-0"></i>
                        <div class="text-center md:text-left">
                            <a href="tel:<?php echo htmlspecialchars(getSetting('contact_phone', '0981881799')); ?>" class="hover:text-green-400 transition-colors block">
                                <?php echo formatPhone(getSetting('contact_phone', '0981881799')); ?>
                            </a>
                        </div>
                    </li>
                    <li class="flex flex-col md:flex-row items-center md:items-start gap-3 text-slate-400">
                        <i class="fas fa-envelope mt-1 text-green-400 flex-shrink-0"></i>
                        <div class="text-center md:text-left">
                            <a href="mailto:<?php echo htmlspecialchars(getSetting('contact_email', 'Fashiontennis8@gmail.com')); ?>" class="hover:text-green-400 transition-colors break-all">
                                <?php echo htmlspecialchars(getSetting('contact_email', 'Fashiontennis8@gmail.com')); ?>
                            </a>
                        </div>
                    </li>
                    <li class="flex flex-col md:flex-row items-center md:items-start gap-3 text-slate-400">
                        <i class="fas fa-map-marker-alt mt-1 text-green-400 flex-shrink-0"></i>
                        <div class="text-center md:text-left">
                            <span><?php echo htmlspecialchars(getSetting('contact_address', '台北市文山區興隆路四段221號')); ?></span>
                        </div>
                    </li>
                    <li class="flex flex-col md:flex-row items-center md:items-start gap-3 text-slate-400">
                        <i class="fas fa-globe mt-1 text-green-400 flex-shrink-0"></i>
                        <div class="text-center md:text-left">
                            <a href="<?php echo htmlspecialchars(getSetting('contact_website', 'https://www.jtzstennis.com')); ?>" target="_blank" class="hover:text-green-400 transition-colors">
                                官方網站
                            </a>
                        </div>
                    </li>
                </ul>
            </div>
        </div>

        <div class="border-t border-white/10 pt-8 flex flex-col md:flex-row justify-between items-center gap-4">
            <p class="text-slate-500 text-sm">
                &copy; <?php echo date('Y'); ?> 風行網球 Fashion Tennis. All Rights Reserved.
            </p>
            <div class="flex gap-6 text-sm">
                <a href="#" class="text-slate-500 hover:text-green-400 transition-colors">隱私權政策</a>
                <a href="#" class="text-slate-500 hover:text-green-400 transition-colors">服務條款</a>
                <a href="https://www.jtzstennis.com" target="_blank" class="text-slate-500 hover:text-green-400 transition-colors">官方網站</a>
            </div>
        </div>
    </div>
</footer>

<script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
<script>AOS.init({ duration: 800, once: true });</script>
</body>
</html>
