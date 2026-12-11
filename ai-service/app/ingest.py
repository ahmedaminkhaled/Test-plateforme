import os
import glob
from pathlib import Path
from typing import Any
import chromadb
from chromadb.utils import embedding_functions

# Directories
BASE_DIR = Path(__file__).resolve().parent.parent.parent
KB_DIR = BASE_DIR / "data" / "knowledge_base"
DB_DIR = BASE_DIR / "ai-service" / "data" / "chroma_db"
COLLECTION_NAME = "testgen_knowledge_base"

def chunk_markdown(content: str, max_chars: int = 1500) -> list[str]:
    """
    Split markdown text into logical chunks based on headers (## or ###),
    ensuring each chunk does not exceed max_chars.
    """
    sections = []
    current_section = []
    
    for line in content.splitlines():
        if line.startswith("## ") or line.startswith("### "):
            if current_section:
                sections.append("\n".join(current_section).strip())
                current_section = []
        current_section.append(line)
        
    if current_section:
        sections.append("\n".join(current_section).strip())
        
    chunks = []
    for sec in sections:
        if not sec:
            continue
        if len(sec) <= max_chars:
            chunks.append(sec)
        else:
            # Sub-split long sections by paragraphs
            paragraphs = sec.split("\n\n")
            curr_chunk = []
            curr_len = 0
            for p in paragraphs:
                if curr_len + len(p) > max_chars and curr_chunk:
                    chunks.append("\n\n".join(curr_chunk).strip())
                    curr_chunk = [p]
                    curr_len = len(p)
                else:
                    curr_chunk.append(p)
                    curr_len += len(p)
            if curr_chunk:
                chunks.append("\n\n".join(curr_chunk).strip())
                
    return chunks

def knowledge_base_manifest() -> list[dict[str, Any]]:
    """Return the source files and their prospective chunk counts."""
    files = sorted(glob.glob(str(KB_DIR / "**" / "*.md"), recursive=True))
    manifest = []
    for file_path in files:
        path = Path(file_path)
        content = path.read_text(encoding="utf-8")
        rel_path = path.relative_to(KB_DIR).as_posix()
        manifest.append({
            "source": rel_path,
            "category": rel_path.split("/", 1)[0],
            "chunks": len(chunk_markdown(content)),
            "bytes": path.stat().st_size,
        })
    return manifest


def index_status() -> dict[str, Any]:
    """Describe the current persistent index without changing it."""
    client = chromadb.PersistentClient(path=str(DB_DIR))
    try:
        collection = client.get_collection(name=COLLECTION_NAME)
        return {"status": "ready", "chunks": collection.count()}
    except Exception:
        return {"status": "not_indexed", "chunks": 0}


def run_ingest() -> dict[str, Any]:
    print(f"[*] Initializing ChromaDB at: {DB_DIR}")
    DB_DIR.mkdir(parents=True, exist_ok=True)
    
    client = chromadb.PersistentClient(path=str(DB_DIR))
    manifest = knowledge_base_manifest()

    # Deleted documents must not survive a knowledge-base reset.
    try:
        client.delete_collection(name=COLLECTION_NAME)
        print(f"[*] Removed previous index: {COLLECTION_NAME}")
    except Exception:
        pass

    if not manifest:
        print("[!] No markdown files found in data/knowledge_base/")
        return {"documents": [], "index": {"status": "not_indexed", "chunks": 0}}

    # Initialize persistent Chroma with default all-MiniLM-L6-v2 embeddings.
    emb_fn = embedding_functions.DefaultEmbeddingFunction()
    collection = client.create_collection(
        name=COLLECTION_NAME,
        embedding_function=emb_fn,
        metadata={"hnsw:space": "cosine"}
    )
        
    print(f"[*] Found {len(manifest)} knowledge base files. Ingesting chunks...")
    
    total_chunks = 0
    for document in manifest:
        rel_path = document["source"]
        category = document["category"]
        content = (KB_DIR / rel_path).read_text(encoding="utf-8")
        chunks = chunk_markdown(content)
        print(f"  -> {rel_path}: {len(chunks)} chunks")
        
        for idx, chunk in enumerate(chunks):
            doc_id = f"{rel_path.replace(os.sep, '_')}_{idx}"
            collection.upsert(
                ids=[doc_id],
                documents=[chunk],
                metadatas=[{
                    "source": rel_path,
                    "category": category,
                    "chunk_index": idx
                }]
            )
            total_chunks += 1
            
    print(f"[+] Ingestion complete! Total chunks indexed: {total_chunks}")
    return {
        "documents": manifest,
        "index": {"status": "ready", "chunks": total_chunks},
    }

if __name__ == "__main__":
    run_ingest()
