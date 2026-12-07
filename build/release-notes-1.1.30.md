References written as a range of whole chapters, such as "John 3-4", are recognized now.

- "John 3-4" means chapters 3 to 4. Before, it wasn't recognized at all: CWM Proclaim saved it without its book, and a CWM ScriptureLinks tag written that way didn't link.
- Every passage source now shows the same chapters for it. Downloaded Bible translations used to read it as chapter 3, verses 1 to 4.
- Bible Brain shows every chapter of a reference that spans chapters, such as "John 3:16-4:2". Before, it showed only the first.
- In the books with a single chapter, such as Jude, "Jude 1-3" is left as it was, since it usually means verses.

For developers: `parseReference()` also reads a bare book name, such as "Psalms", as the whole book when the caller passes `allowBookOnly: true`.
