<?php
session_start();

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
} // Ensure the directory exists

$sort = isset($_GET['sort']) ? $_GET['sort'] : 'date_desc';
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

$files = array_diff(scandir($uploadDir), array('.', '..'));
$filesData = [];

function searchFileContent($filePath, $ext, $search) {
    $textExtensions = ['txt', 'md', 'log', 'php', 'js', 'html', 'css', 'json', 'py', 'java', 'cpp', 'csv'];
    
    // Search plain text files
    if (in_array($ext, $textExtensions) && filesize($filePath) < 5 * 1024 * 1024) {
        $content = file_get_contents($filePath);
        return stripos($content, $search) !== false;
    }
    
    // Search inside .docx (Word) files by extracting the XML content
    if ($ext === 'docx' && class_exists('ZipArchive')) {
        $zip = new ZipArchive;
        if ($zip->open($filePath) === true) {
            if (($index = $zip->locateName('word/document.xml')) !== false) {
                $data = $zip->getFromIndex($index);
                $zip->close();
                // Strip XML tags to get raw text
                $text = strip_tags(str_replace(['<w:p', '</w:p>'], ["\n<w:p", "\n</w:p>"], $data));
                return stripos($text, $search) !== false;
            }
            $zip->close();
        }
    }
    
    // Search inside .pdf files (Basic raw search, might only find uncompressed text)
    if ($ext === 'pdf' && filesize($filePath) < 10 * 1024 * 1024) {
         $content = file_get_contents($filePath);
         if (stripos($content, $search) !== false) {
             return true;
         }
    }

    return false;
}

foreach ($files as $file) {
    $filePath = $uploadDir . $file;
    
    if ($search !== '') {
        $nameMatch = stripos($file, $search) !== false;
        $contentMatch = false;
        
        if (!$nameMatch) {
            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            $contentMatch = searchFileContent($filePath, $ext, $search);
        }
        
        if (!$nameMatch && !$contentMatch) {
            continue; // Skip if neither name nor content matches
        }
    }

    $filesData[] = [
        'name' => $file,
        'size' => filesize($filePath),
        'date' => filemtime($filePath)
    ];
}

usort($filesData, function($a, $b) use ($sort) {
    switch ($sort) {
        case 'name_asc':
            return strcasecmp($a['name'], $b['name']);
        case 'name_desc':
            return strcasecmp($b['name'], $a['name']);
        case 'size_desc':
            return $b['size'] <=> $a['size'];
        case 'size_asc':
            return $a['size'] <=> $b['size'];
        case 'date_asc':
            return $a['date'] <=> $b['date'];
        case 'date_desc':
        default:
            return $b['date'] <=> $a['date'];
    }
});

// Function to format file size
function formatBytes($bytes, $precision = 2) {
    if ($bytes === 0) return '0 B';
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Secure File Center for uploading, downloading, and permanently deleting files.">
    <title>Secure File Center | File Manager</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-gradient: linear-gradient(135deg, #09090b, #18181b, #27272a);
            --card-bg: rgba(255, 255, 255, 0.03);
            --border-color: rgba(255, 255, 255, 0.08);
            --text-main: #f4f4f5;
            --text-muted: #a1a1aa;
            --primary: #10b981;
            --primary-hover: #059669;
            --danger: #ef4444;
            --danger-hover: #dc2626;
            --info: #3b82f6;
            --info-hover: #2563eb;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-gradient);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 3rem 2rem;
        }

        .container {
            max-width: 1100px;
            width: 100%;
        }

        h1 {
            text-align: center;
            font-weight: 600;
            margin-bottom: 3rem;
            font-size: 3rem;
            letter-spacing: -1px;
            background: linear-gradient(to right, #60a5fa, #34d399);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        .alert {
            padding: 1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            gap: 12px;
            backdrop-filter: blur(12px);
            animation: slideDown 0.4s ease forwards;
            opacity: 0;
            transform: translateY(-10px);
        }
        .alert.success { border-left: 4px solid var(--primary); }
        .alert.error { border-left: 4px solid var(--danger); }

        .upload-section {
            background: var(--card-bg);
            border: 2px dashed var(--border-color);
            border-radius: 20px;
            padding: 4rem 2rem;
            text-align: center;
            margin-bottom: 4rem;
            backdrop-filter: blur(16px);
            transition: all 0.3s ease;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            position: relative;
            overflow: hidden;
        }
        .upload-section::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0; bottom: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.01), rgba(255,255,255,0));
            z-index: 0;
        }
        .upload-section:hover, .upload-section.dragover {
            border-color: var(--info);
            background: rgba(255,255,255,0.05);
            transform: translateY(-2px);
        }
        
        .upload-content {
            position: relative;
            z-index: 1;
        }

        .upload-icon {
            font-size: 4rem;
            color: var(--info);
            margin-bottom: 1.5rem;
            filter: drop-shadow(0 0 10px rgba(59, 130, 246, 0.4));
        }

        .file-input-wrapper {
            position: relative;
            display: inline-block;
            margin-bottom: 1.5rem;
            margin-top: 1rem;
        }
        .file-input-wrapper input[type=file] {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            z-index: 2;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0.875rem 2rem;
            border: none;
            border-radius: 50px;
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            color: #fff;
            position: relative;
            z-index: 1;
        }
        .btn-primary { background: var(--info); box-shadow: 0 4px 14px 0 rgba(59, 130, 246, 0.39); }
        .btn-primary:hover { background: var(--info-hover); transform: translateY(-2px); box-shadow: 0 6px 20px rgba(59, 130, 246, 0.5); }
        .btn-success { background: var(--primary); box-shadow: 0 4px 14px 0 rgba(16, 185, 129, 0.39); }
        .btn-success:hover { background: var(--primary-hover); transform: translateY(-2px); box-shadow: 0 6px 20px rgba(16, 185, 129, 0.5); }

        .section-title {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 2rem;
            font-weight: 600;
            font-size: 1.5rem;
            color: var(--text-main);
        }

        .files-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
        }

        .file-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 1.5rem;
            backdrop-filter: blur(12px);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex;
            flex-direction: column;
            gap: 1.25rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .file-card:hover {
            transform: translateY(-6px) scale(1.02);
            box-shadow: 0 15px 30px rgba(0,0,0,0.3);
            border-color: rgba(255,255,255,0.15);
            background: rgba(255,255,255,0.06);
        }

        .file-icon {
            font-size: 3rem;
            color: var(--text-muted);
            transition: color 0.3s ease;
        }
        .file-card:hover .file-icon {
            color: var(--info);
        }

        .file-info {
            flex-grow: 1;
            overflow: hidden;
        }
        .file-name {
            font-weight: 600;
            font-size: 1.15rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 0.35rem;
        }
        .file-size {
            font-size: 0.9rem;
            color: var(--text-muted);
            font-weight: 300;
        }

        .file-actions {
            display: flex;
            gap: 0.75rem;
            margin-top: auto;
        }
        
        .btn-icon {
            padding: 0.6rem 1rem;
            border-radius: 10px;
            flex: 1;
            justify-content: center;
            font-size: 0.95rem;
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-main);
            border: 1px solid transparent;
        }
        .btn-download:hover { background: rgba(59, 130, 246, 0.1); color: var(--info); border-color: rgba(59, 130, 246, 0.3); transform: translateY(-2px); }
        .btn-delete:hover { background: rgba(239, 68, 68, 0.1); color: var(--danger); border-color: rgba(239, 68, 68, 0.3); transform: translateY(-2px); }

        @keyframes slideDown { to { opacity: 1; transform: translateY(0); } }

        /* Empty state */
        .empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 5rem 2rem;
            color: var(--text-muted);
            background: var(--card-bg);
            border-radius: 20px;
            border: 1px dashed var(--border-color);
            backdrop-filter: blur(10px);
        }
        .empty-state i {
            font-size: 3.5rem;
            margin-bottom: 1.5rem;
            opacity: 0.4;
        }
        
        /* Modal for confirm discard */
        .modal-overlay {
            display: none;
            position: fixed; top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.7);
            backdrop-filter: blur(5px);
            z-index: 100;
            align-items: center; justify-content: center;
        }
        .modal {
            background: #18181b;
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 2rem;
            max-width: 400px;
            width: 90%;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0,0,0,0.5);
        }
        .modal h3 { margin-bottom: 1rem; color: var(--text-main); }
        .modal p { color: var(--text-muted); margin-bottom: 1.5rem; }
        .modal-actions { display: flex; gap: 1rem; justify-content: center; }
        .modal-btn { padding: 0.75rem 1.5rem; border-radius: 8px; border: none; cursor: pointer; font-weight: 600; transition: all 0.2s; }
        .modal-cancel { background: rgba(255,255,255,0.1); color: #fff; }
        .modal-cancel:hover { background: rgba(255,255,255,0.2); }
        .modal-confirm { background: var(--danger); color: #fff; }
        .modal-confirm:hover { background: var(--danger-hover); }

    </style>
</head>
<body>
    <div class="container">
        <h1>Secure File Center</h1>

        <?php if(isset($_SESSION['message'])): ?>
            <div class="alert <?php echo htmlspecialchars($_SESSION['msg_type']); ?>">
                <i class="fa-solid <?php echo $_SESSION['msg_type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
                <?php 
                    echo htmlspecialchars($_SESSION['message']); 
                    unset($_SESSION['message']);
                    unset($_SESSION['msg_type']);
                ?>
            </div>
        <?php endif; ?>

        <div class="upload-section" id="dropZone">
            <div class="upload-content">
                <i class="fa-solid fa-cloud-arrow-up upload-icon"></i>
                <h2 style="margin-bottom: 0.75rem; font-weight: 600;">Upload a new file</h2>
                <p style="color: var(--text-muted); margin-bottom: 1.5rem; font-weight: 300;">Drag & drop or click to select files directly from your computer.</p>
                
                <form action="upload.php" method="POST" enctype="multipart/form-data" id="uploadForm">
                    <div id="inputWrapper" style="display: flex; gap: 1rem; justify-content: center; flex-wrap: wrap; margin-bottom: 1.5rem; margin-top: 1rem;">
                        <div class="file-input-wrapper" style="margin: 0;">
                            <button type="button" class="btn btn-primary" id="selectBtn">
                                <i class="fa-solid fa-file-circle-plus"></i> Browse Files
                            </button>
                            <input type="file" name="fileToUpload[]" id="fileInput" multiple>
                        </div>
                        <div class="file-input-wrapper" style="margin: 0;">
                            <button type="button" class="btn btn-primary" id="selectFolderBtn" style="background: #8b5cf6; box-shadow: 0 4px 14px 0 rgba(139, 92, 246, 0.39);">
                                <i class="fa-solid fa-folder-plus"></i> Browse Folder
                            </button>
                            <input type="file" name="fileToUpload[]" id="folderInput" webkitdirectory directory multiple>
                        </div>
                    </div>
                    <div id="selectedFileName" style="margin-bottom: 1.5rem; font-weight: 600; color: var(--info); font-size: 1.1rem; letter-spacing: 0.5px;"></div>
                    <div style="display: flex; gap: 1rem; justify-content: center;">
                        <button type="submit" class="btn btn-success" id="uploadBtn" style="display: none; min-width: 200px;">
                            <i class="fa-solid fa-upload"></i> Upload Now
                        </button>
                        <button type="button" class="btn" id="cancelBtn" style="display: none; background: rgba(255,255,255,0.1); color: #fff;">
                            <i class="fa-solid fa-xmark"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem;">
            <div class="section-title" style="margin-bottom: 0;">
                <i class="fa-solid fa-hard-drive"></i> Your Files
            </div>
            
            <form method="GET" action="" style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; margin: 0;">
                <div class="search-wrapper" style="position: relative;">
                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 1.25rem; top: 50%; transform: translateY(-50%); color: var(--text-muted);"></i>
                    <input type="text" name="search" placeholder="Search files & content..." value="<?php echo htmlspecialchars($search); ?>" style="background: rgba(255, 255, 255, 0.05); color: var(--text-main); border: 1px solid var(--border-color); padding: 0.75rem 1rem 0.75rem 2.75rem; border-radius: 50px; font-family: 'Inter', sans-serif; outline: none; width: 260px; font-size: 0.95rem;">
                </div>
                
                <div class="sort-wrapper" style="display: flex; align-items: center; gap: 0.5rem;">
                    <select name="sort" id="sortSelect" onchange="this.form.submit()" style="background: #18181b; color: var(--text-main); border: 1px solid var(--border-color); padding: 0.75rem 1.25rem; border-radius: 50px; font-family: 'Inter', sans-serif; cursor: pointer; outline: none; font-size: 0.95rem;">
                        <option value="date_desc" <?php echo $sort === 'date_desc' ? 'selected' : ''; ?>>Newest First</option>
                        <option value="date_asc" <?php echo $sort === 'date_asc' ? 'selected' : ''; ?>>Oldest First</option>
                        <option value="name_asc" <?php echo $sort === 'name_asc' ? 'selected' : ''; ?>>Name (A-Z)</option>
                        <option value="name_desc" <?php echo $sort === 'name_desc' ? 'selected' : ''; ?>>Name (Z-A)</option>
                        <option value="size_desc" <?php echo $sort === 'size_desc' ? 'selected' : ''; ?>>Largest First</option>
                        <option value="size_asc" <?php echo $sort === 'size_asc' ? 'selected' : ''; ?>>Smallest First</option>
                    </select>
                </div>
            </form>
        </div>

        <div class="files-grid">
            <?php if (empty($filesData)): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-box-open"></i>
                    <h3 style="margin-bottom: 0.5rem; font-weight: 500;">
                        <?php echo $search !== '' ? 'No matching files found' : 'No files uploaded yet'; ?>
                    </h3>
                    <p style="font-weight: 300;">
                        <?php echo $search !== '' ? 'Try adjusting your search or clear the filter.' : 'Be the first to upload a file using the form above.'; ?>
                    </p>
                </div>
            <?php else: ?>
                <?php foreach($filesData as $fileItem): 
                    $file = $fileItem['name'];
                    $filePath = $uploadDir . $file;
                    $size = $fileItem['size'];
                    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                    
                    // Determine icon
                    $icon = "fa-file";
                    if(in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'])) $icon = "fa-file-image";
                    elseif(in_array($ext, ['mp4', 'mkv', 'avi', 'mov'])) $icon = "fa-file-video";
                    elseif(in_array($ext, ['mp3', 'wav', 'ogg'])) $icon = "fa-file-audio";
                    elseif(in_array($ext, ['pdf'])) $icon = "fa-file-pdf";
                    elseif(in_array($ext, ['zip', 'rar', '7z', 'gz', 'tar'])) $icon = "fa-file-zipper";
                    elseif(in_array($ext, ['doc', 'docx'])) $icon = "fa-file-word";
                    elseif(in_array($ext, ['xls', 'xlsx', 'csv'])) $icon = "fa-file-excel";
                    elseif(in_array($ext, ['ppt', 'pptx'])) $icon = "fa-file-powerpoint";
                    elseif(in_array($ext, ['txt', 'md', 'log'])) $icon = "fa-file-lines";
                    elseif(in_array($ext, ['php', 'js', 'html', 'css', 'json', 'py', 'java', 'cpp'])) $icon = "fa-file-code";
                ?>
                <div class="file-card">
                    <div style="display: flex; gap: 1.25rem; align-items: center;">
                        <i class="fa-solid <?php echo $icon; ?> file-icon"></i>
                        <div class="file-info">
                            <div class="file-name" title="<?php echo htmlspecialchars($file); ?>">
                                <?php echo htmlspecialchars($file); ?>
                            </div>
                            <div class="file-size"><?php echo formatBytes($size); ?></div>
                        </div>
                    </div>
                    <div class="file-actions">
                        <a href="download.php?file=<?php echo urlencode($file); ?>" class="btn btn-icon btn-download" title="Download">
                            <i class="fa-solid fa-download"></i>
                        </a>
                        <button type="button" class="btn btn-icon btn-delete" onclick="confirmDelete('<?php echo urlencode($file); ?>')" title="Permanently Delete">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="modal-overlay" id="deleteModal">
        <div class="modal">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 3rem; color: var(--danger); margin-bottom: 1rem;"></i>
            <h3>Delete File?</h3>
            <p>Are you sure you want to permanently delete this file? This action cannot be undone.</p>
            <div class="modal-actions">
                <button class="modal-btn modal-cancel" onclick="closeModal()">Cancel</button>
                <a href="#" id="confirmDeleteBtn" class="modal-btn modal-confirm">Delete Permanently</a>
            </div>
        </div>
    </div>

    <script>
        const fileInput = document.getElementById('fileInput');
        const folderInput = document.getElementById('folderInput');
        const selectedFileName = document.getElementById('selectedFileName');
        const uploadBtn = document.getElementById('uploadBtn');
        const cancelBtn = document.getElementById('cancelBtn');
        const dropZone = document.getElementById('dropZone');
        const inputWrapper = document.getElementById('inputWrapper');

        // File selection handling
        fileInput.addEventListener('change', function(e) {
            if(this.files.length > 0) folderInput.value = '';
            handleFiles(this.files);
        });

        folderInput.addEventListener('change', function(e) {
            if(this.files.length > 0) fileInput.value = '';
            handleFiles(this.files);
        });

        cancelBtn.addEventListener('click', function() {
            fileInput.value = '';
            folderInput.value = '';
            handleFiles([]);
        });

        function handleFiles(files) {
            if (files && files.length > 0) {
                if (files.length === 1) {
                    selectedFileName.innerHTML = `<i class="fa-regular fa-file"></i> ${files[0].name}`;
                } else {
                    selectedFileName.innerHTML = `<i class="fa-solid fa-copy"></i> ${files.length} files selected`;
                }
                uploadBtn.style.display = 'inline-flex';
                cancelBtn.style.display = 'inline-flex';
                inputWrapper.style.display = 'none';
            } else {
                selectedFileName.textContent = '';
                uploadBtn.style.display = 'none';
                cancelBtn.style.display = 'none';
                inputWrapper.style.display = 'flex';
            }
        }

        // Drag and drop handling
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults (e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, highlight, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, unhighlight, false);
        });

        function highlight(e) {
            dropZone.classList.add('dragover');
        }

        function unhighlight(e) {
            dropZone.classList.remove('dragover');
        }

        dropZone.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            let dt = e.dataTransfer;
            let files = dt.files;
            fileInput.files = files; // Assign files to input
            handleFiles(files);
        }

        // Custom Modal Logic
        const modal = document.getElementById('deleteModal');
        const confirmBtn = document.getElementById('confirmDeleteBtn');

        function confirmDelete(fileName) {
            confirmBtn.href = `delete.php?file=${fileName}`;
            modal.style.display = 'flex';
        }

        function closeModal() {
            modal.style.display = 'none';
        }

        // Close modal if clicked outside
        window.onclick = function(event) {
            if (event.target == modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>
