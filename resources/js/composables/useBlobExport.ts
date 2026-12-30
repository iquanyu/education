import { ref } from 'vue';

/**
 * blob 导出（xlsx 等）：fetch 下载 + 浏览器保存。
 */
export function useBlobExport() {
    const isExporting = ref(false);

    const exportBlob = async (
        url: string,
        filename: string,
    ): Promise<boolean> => {
        isExporting.value = true;

        try {
            const res = await fetch(url, {
                headers: { Accept: 'application/octet-stream' },
            });

            if (!res.ok) {
                throw new Error(`导出失败（${res.status}）`);
            }

            const blob = await res.blob();
            const objectUrl = URL.createObjectURL(blob);

            const a = document.createElement('a');
            a.href = objectUrl;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(objectUrl);

            return true;
        } catch (error) {
            console.error(error);

            return false;
        } finally {
            isExporting.value = false;
        }
    };

    return { isExporting, exportBlob };
}
